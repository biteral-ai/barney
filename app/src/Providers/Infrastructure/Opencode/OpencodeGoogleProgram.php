<?php

declare(strict_types=1);

namespace App\Providers\Infrastructure\Opencode;

use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\CredentialRefusedByProvider;
use App\Providers\Application\Port\ModelTokens;
use App\Providers\Application\Port\ToolAccess;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Port\TurnRequest;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\ProviderModel;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpFailure;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Providers, Infrastructure: Google's Gemini models (Gemini 4 Neon first), driven through opencode,
 * the open-source agent program (docs/decisions/2026-11-29-opencode-google.md).
 *
 * The image downloads the pinned release from opencode's GitHub releases (the x64 "baseline" build,
 * which runs on any x86-64 processor) and checks it against the SHA-256 digest GitHub gives for that
 * file, taken when the version was chosen.
 *
 * A turn runs `opencode run --format json` (one JSON event per line) on the `barney` agent, with
 * the whole of Barney's configuration given as OPENCODE_CONFIG_CONTENT, which opencode merges last,
 * over the repository's own opencode configuration. Its permissions deny everything first and then
 * allow only what the turn's ToolAccess allows (opencode keeps the last rule that matches), at the
 * top level and on the agent, so neither a repository's rules nor another agent's widen them. A
 * permission opencode would ask for is refused in `run`, never waited on. Barney's instructions are
 * an `instructions` file and its skills a `skills.paths` folder, both in the turn's folder, the
 * only folder outside the clone the agent may read.
 *
 * Paid with a Google AI Studio API key (GEMINI_API_KEY), billed per token: there is no subscription
 * and no usage limit to report. opencode names no model in its output, so the tokens are put on
 * the model the turn was started with. Each step says what it cost (opencode's own reckoning from
 * the models' list prices); the turn's cost is their sum.
 */
final readonly class OpencodeGoogleProgram implements AgentProgram
{
	public const string RELEASES = 'https://api.github.com/repos/anomalyco/opencode/releases/tags/v';
	public const string ASSET = 'opencode-linux-x64-baseline.tar.gz';

	/** The agent every turn runs as, defined in the turn's configuration. */
	public const string AGENT = 'barney';

	/** opencode's tools in the words every program's progress uses (AgentProgram::describeProgress). */
	private const array ACTIONS = ['read' => 'Read', 'grep' => 'Grep', 'glob' => 'Glob', 'list' => 'Glob', 'skill' => 'Skill'];

	/** opencode's permissions for ToolAccess::ReadOnly, after denying everything. */
	public const array READ_ONLY_PERMISSIONS = ['read', 'glob', 'grep', 'list', 'skill'];

	private const string PROVIDER = 'google';

	public const string MODELS = 'https://generativelanguage.googleapis.com/v1beta/models';

	/** More pages than any account has models: a listing that never ends stops here. */
	private const int MAX_PAGES = 10;

	public function __construct(private HttpClientInterface $http)
	{
	}

	public function releaseChecksum(string $version): string
	{
		if (1 !== preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
			throw new \InvalidArgumentException('A version is three numbers, like 1.19.6.');
		}
		$release = $this->http->request('GET', self::RELEASES.$version, ['timeout' => 20, 'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'barney']]);
		$status = $release->getStatusCode();
		if (403 === $status || 429 === $status) {
			throw new \RuntimeException('GitHub refused to answer for now (it limits how often it is asked without an account). Try again in an hour.');
		}
		if (200 !== $status) {
			throw new \RuntimeException('opencode '.$version.' was not found on its GitHub releases.');
		}
		$assets = $release->toArray()['assets'] ?? null;
		foreach (\is_array($assets) ? $assets : [] as $asset) {
			if (\is_array($asset) && self::ASSET === ($asset['name'] ?? null)) {
				$digest = $asset['digest'] ?? null;
				if (\is_string($digest) && 1 === preg_match('/^sha256:([a-f0-9]{64})$/D', $digest, $match)) {
					return $match[1];
				}
			}
		}

		throw new \RuntimeException('The release of opencode '.$version.' has no SHA-256 digest for '.self::ASSET.'.');
	}

	public function testedVersion(): string
	{
		return '1.19.6';
	}

	public function imageInstructions(string $version, string $checksum): string
	{
		$url = 'https://github.com/anomalyco/opencode/releases/download/v'.$version.'/'.self::ASSET;

		return implode("\n", [
			'# opencode '.$version.', checked against its release checksum (Providers context)',
			'RUN curl -fsSL -o /tmp/opencode.tar.gz '.$url.' \\',
			' && echo "'.$checksum.'  /tmp/opencode.tar.gz" | sha256sum -c - \\',
			' && tar -xzf /tmp/opencode.tar.gz --no-same-owner -C /usr/local/bin opencode \\',
			' && chmod 755 /usr/local/bin/opencode && rm /tmp/opencode.tar.gz',
			'ENV OPENCODE_DISABLE_AUTOUPDATE=1 OPENCODE_DISABLE_LSP_DOWNLOAD=1 OPENCODE_DISABLE_DEFAULT_PLUGINS=1',
			'',
		]);
	}

	public function credentialKinds(): array
	{
		return [CredentialKind::ApiKey];
	}

	public function credentialVariable(CredentialKind $kind): string
	{
		return match ($kind) {
			CredentialKind::ApiKey => 'GEMINI_API_KEY',
			CredentialKind::SubscriptionToken => throw new \InvalidArgumentException('Gemini through opencode is paid with an API key only.'),
		};
	}

	public function turnFiles(TurnRequest $request): array
	{
		return [];
	}

	public function turnCommand(TurnRequest $request, string $model): array
	{
		$command = ['env', 'OPENCODE_CONFIG_CONTENT='.json_encode($this->configuration($request), \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR),
			'opencode', 'run', '--format', 'json', '--agent', self::AGENT, '--model', self::PROVIDER.'/'.$model];
		if (null !== $request->sessionId) {
			array_push($command, '--session', self::session($request->sessionId) ?? throw new \InvalidArgumentException('That is not an opencode session.'));
		}
		// After `--`, a message that starts with a dash is still the message.
		array_push($command, '--', $request->message);

		return $command;
	}

	/**
	 * Google's models in opencode's catalog, without its `google/` prefix (added in turnCommand()).
	 * Gemini 4 Neon is the default: opencode's own default is not Google's.
	 */
	/**
	 * Google's models listing (`GET /v1beta/models`, the key in the `x-goog-api-key` header, never
	 * in the address), page by page, keeping the Gemini models that generate content. The newest
	 * stable model of each family (`gemini-<version>-<family>`, by its version) is current; previews,
	 * experiments, aliases and numbered snapshots are listed but never current. The listing says
	 * nothing of images or effort.
	 */
	public function listModels(CredentialKind $kind, #[\SensitiveParameter] string $credential): array
	{
		if (CredentialKind::ApiKey !== $kind) {
			throw new \InvalidArgumentException('Gemini through opencode takes an API key only.');
		}
		try {
			$listed = [];
			$token = null;
			for ($page = 0; $page < self::MAX_PAGES; ++$page) {
				$response = $this->http->request('GET', self::MODELS, ['timeout' => 20, 'headers' => ['x-goog-api-key' => $credential], 'query' => ['pageSize' => 1000] + (null === $token ? [] : ['pageToken' => $token])]);
				$status = $response->getStatusCode();
				if (400 === $status || 401 === $status || 403 === $status) {
					$body = json_decode($response->getContent(false), true);
					$said = \is_array($body) && \is_array($body['error'] ?? null) && \is_string($body['error']['message'] ?? null) && '' !== trim($body['error']['message']) ? 'Google: '.trim($body['error']['message']) : null;
					throw new CredentialRefusedByProvider($said ?? 'Google refused the API key (wrong, deleted, or without access to the Gemini API).');
				}
				if (200 !== $status) {
					throw new \RuntimeException('Google\'s models listing answered with status '.$status.'.');
				}
				$body = $response->toArray(false);
				foreach (\is_array($body['models'] ?? null) ? $body['models'] : [] as $model) {
					if (\is_array($model)) {
						$listed[] = $model;
					}
				}
				$token = \is_string($body['nextPageToken'] ?? null) && '' !== $body['nextPageToken'] ? $body['nextPageToken'] : null;
				if (null === $token) {
					return self::catalogue($listed);
				}
			}

			throw new \RuntimeException('Google\'s models listing did not end.');
		} catch (HttpFailure $failure) {
			throw new \RuntimeException('Google\'s models listing could not be read: '.$failure->getMessage(), 0, $failure);
		}
	}

	/**
	 * The listed Gemini models that generate content, newest version first.
	 *
	 * @param list<array<mixed>> $listed
	 *
	 * @return list<ProviderModel>
	 */
	private static function catalogue(array $listed): array
	{
		$found = [];
		$newest = [];
		foreach ($listed as $model) {
			$methods = $model['supportedGenerationMethods'] ?? null;
			if (!\is_string($model['name'] ?? null) || 1 !== preg_match('/^models\/(gemini-(\d+(?:\.\d+)?)(?:-([a-z0-9.-]+))?)$/D', $model['name'], $match)
				|| !\is_array($methods) || !\in_array('generateContent', $methods, true)) {
				continue;
			}
			$family = $match[3] ?? '';
			$stable = 1 !== preg_match('/(?:^|-)(?:preview|exp|experimental|latest|\d{3})(?:-|$)/', $family);
			$found[] = ['model' => $model, 'id' => $match[1], 'version' => $match[2], 'family' => $family, 'stable' => $stable];
			if ($stable && (!isset($newest[$family]) || version_compare($match[2], $newest[$family], '>'))) {
				$newest[$family] = $match[2];
			}
		}
		usort($found, static fn (array $a, array $b): int => 0 !== version_compare($b['version'], $a['version']) ? version_compare($b['version'], $a['version']) : strcmp($a['id'], $b['id']));
		$models = [];
		foreach ($found as $each) {
			$model = $each['model'];
			try {
				$models[] = new ProviderModel(
					$each['id'],
					\is_string($model['displayName'] ?? null) && '' !== trim($model['displayName']) ? $model['displayName'] : $each['id'],
					$each['stable'] && ($newest[$each['family']] ?? null) === $each['version'],
					\is_int($model['inputTokenLimit'] ?? null) && $model['inputTokenLimit'] > 0 ? $model['inputTokenLimit'] : null,
					maxOutput: \is_int($model['outputTokenLimit'] ?? null) && $model['outputTokenLimit'] > 0 ? $model['outputTokenLimit'] : null,
				);
			} catch (\InvalidArgumentException) {
				// A name or id Barney would not put on a command line is left out.
			}
		}

		return $models;
	}

	public function models(): array
	{
		return [
			'gemini-4-neon' => 'Gemini 4 Neon',
			'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash Lite',
		];
	}

	public function defaultModel(): string
	{
		return 'gemini-4-neon';
	}

	/**
	 * opencode names a reasoning effort per model (`--variant`), and the names of Gemini 4 Neon's are
	 * not documented: none is offered until they are known.
	 */
	public function effortLevels(): array
	{
		return [];
	}

	public function recommendedEffort(): ?string
	{
		return null;
	}

	/**
	 * Paid per token with an API key: no windows, only what Google bills.
	 */
	public function reportsLimits(CredentialKind $kind): bool
	{
		return false;
	}

	public function lightModel(): string
	{
		return 'gemini-3.5-flash-lite';
	}

	public function describeProgress(string $lines): array
	{
		$described = [];
		foreach (explode("\n", $lines) as $line) {
			$event = json_decode(trim($line), true);
			if (!\is_array($event) || !\is_array($event['part'] ?? null)) {
				continue;
			}
			$part = $event['part'];
			if ('tool_use' === ($event['type'] ?? null) && \is_string($part['tool'] ?? null)) {
				$input = \is_array($part['state'] ?? null) && \is_array($part['state']['input'] ?? null) ? $part['state']['input'] : [];
				$subject = $input['filePath'] ?? $input['pattern'] ?? $input['name'] ?? $input['path'] ?? '';
				$described[] = (self::ACTIONS[$part['tool']] ?? $part['tool']).(\is_string($subject) && '' !== $subject ? ' '.mb_substr($subject, 0, 160) : '');
			} elseif ('text' === ($event['type'] ?? null) && \is_string($part['text'] ?? null) && '' !== trim($part['text'])) {
				$described[] = '“'.mb_substr(trim((string) preg_replace('/\s+/', ' ', $part['text'])), 0, 160).'”';
			}
		}

		return $described;
	}

	/**
	 * The reply is the text of the turn's last step (the earlier steps' text came before their tool
	 * calls). The tokens are the sum of every step's: opencode counts input without the cached part,
	 * and output without the reasoning, which is billed as output, so both are added to output here.
	 */
	public function readTurn(string $output, string $model): TurnOutcome
	{
		$texts = [];
		$sessionId = null;
		$errored = false;
		$finish = null;
		$counts = ['input' => 0, 'output' => 0, 'cacheRead' => 0, 'cacheWrite' => 0];
		$cost = null;
		foreach (explode("\n", $output) as $line) {
			$event = json_decode(trim($line), true);
			if (!\is_array($event)) {
				continue;
			}
			$sessionId = self::session($event['sessionID'] ?? null) ?? $sessionId;
			$part = \is_array($event['part'] ?? null) ? $event['part'] : [];
			switch ($event['type'] ?? null) {
				case 'step_start':
					$texts = [];
					break;
				case 'text':
					if (\is_string($part['text'] ?? null) && '' !== trim($part['text'])) {
						$texts[] = trim($part['text']);
					}
					break;
				case 'step_finish':
					$finish = \is_string($part['reason'] ?? null) ? $part['reason'] : '';
					$tokens = \is_array($part['tokens'] ?? null) ? $part['tokens'] : [];
					$cache = \is_array($tokens['cache'] ?? null) ? $tokens['cache'] : [];
					$counts['input'] += $this->int($tokens['input'] ?? 0);
					$counts['output'] += $this->int($tokens['output'] ?? 0) + $this->int($tokens['reasoning'] ?? 0);
					$counts['cacheRead'] += $this->int($cache['read'] ?? 0);
					$counts['cacheWrite'] += $this->int($cache['write'] ?? 0);
					if (\is_int($part['cost'] ?? null) || \is_float($part['cost'] ?? null)) {
						$cost = ($cost ?? 0.0) + max(0.0, (float) $part['cost']);
					}
					break;
				case 'error':
					$errored = true;
					break;
			}
		}
		$tokens = 0 === array_sum($counts) ? [] : [new ModelTokens($model, $counts['input'], $counts['output'], $counts['cacheRead'], $counts['cacheWrite'])];

		return new TurnOutcome(implode("\n\n", $texts), $sessionId, $errored || null === $finish || 'error' === $finish, $tokens, null, $cost);
	}

	/**
	 * The turn's whole opencode configuration.
	 *
	 * @return array<string, mixed>
	 */
	private function configuration(TurnRequest $request): array
	{
		$permissions = $this->permissions($request);
		$agent = ['mode' => 'primary', 'permission' => $permissions];
		if ($request->light) {
			$agent['prompt'] = 'You do one small task and answer with its result only.';
		}
		$configuration = [
			'$schema' => 'https://opencode.ai/config.json',
			'autoupdate' => false,
			'share' => 'disabled',
			'snapshot' => false,
			'permission' => $permissions,
			'agent' => [self::AGENT => $agent],
		];
		if (null !== $request->instructionsFile()) {
			$configuration['instructions'] = [$request->instructionsFile()];
		}
		if (null !== $request->skillsFolder()) {
			$configuration['skills'] = ['paths' => [$request->skillsFolder()]];
		}

		return $configuration;
	}

	/**
	 * Everything denied first, then what the turn allows: opencode keeps the last rule that matches.
	 *
	 * @return array<string, string|array<string, string>>
	 */
	private function permissions(TurnRequest $request): array
	{
		$permissions = ['*' => 'deny'];
		if (ToolAccess::ReadOnly === $request->tools) {
			foreach (self::READ_ONLY_PERMISSIONS as $permission) {
				$permissions[$permission] = 'allow';
			}
		}
		$permissions['external_directory'] = null === $request->folder || ToolAccess::None === $request->tools ? 'deny' : ['*' => 'deny', $request->folder.'/*' => 'allow'];

		return $permissions;
	}

	private function int(mixed $value): int
	{
		return \is_int($value) ? $value : (\is_float($value) ? (int) $value : 0);
	}

	/**
	 * An opencode session id (`ses_` and letters or digits), or null: what a turn printed is not
	 * trusted to name the session the next turn resumes.
	 */
	private static function session(mixed $id): ?string
	{
		return \is_string($id) && 1 === preg_match('/^ses_[A-Za-z0-9]{8,64}$/D', $id) ? $id : null;
	}
}
