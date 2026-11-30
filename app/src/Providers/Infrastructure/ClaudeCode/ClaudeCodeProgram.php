<?php

declare(strict_types=1);

namespace App\Providers\Infrastructure\ClaudeCode;

use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\ModelTokens;
use App\Providers\Application\Port\ReportedLimits;
use App\Providers\Application\Port\ToolAccess;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Port\TurnRequest;
use App\Providers\Domain\Provider\CredentialKind;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Providers, Infrastructure: Claude Code, driven as its command-line program
 * (docs/decisions/2026-11-27-claude-conversations.md).
 *
 * The image downloads the pinned release from Anthropic's release server and checks it against
 * the checksum Barney took from that release's manifest when the version was chosen. A turn runs
 * `claude -p` with stream-json output, the repository's own settings only
 * (`--setting-sources project`), no MCP servers but those Barney passes, Barney's instructions by
 * flag, and exactly the tools the turn's ToolAccess allows (`--permission-mode dontAsk` refuses
 * the rest). Barney's skills reach it as a plugin: the turn's folder is laid out as one (its
 * `skills/` plus the manifest this adapter adds), given by `--plugin-dir`. The usage limits come
 * with the turn as a `rate_limit_event`.
 */
final readonly class ClaudeCodeProgram implements AgentProgram
{
	public const string RELEASES = 'https://downloads.claude.ai/claude-code-releases';

	/** Reading and searching, and the skills: Claude Code's names for ToolAccess::ReadOnly. */
	public const array READ_ONLY_TOOLS = ['Read', 'Grep', 'Glob', 'Skill'];

	public function __construct(private HttpClientInterface $http)
	{
	}

	public function releaseChecksum(string $version): string
	{
		if (1 !== preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
			throw new \InvalidArgumentException('A version is three numbers, like 2.1.289.');
		}
		$manifest = $this->http->request('GET', self::RELEASES.'/'.$version.'/manifest.json', ['timeout' => 20]);
		if (200 !== $manifest->getStatusCode()) {
			throw new \RuntimeException('Claude Code '.$version.' was not found on Anthropic\'s release server.');
		}
		$platforms = $manifest->toArray()['platforms'] ?? null;
		$platform = \is_array($platforms) ? ($platforms['linux-x64'] ?? null) : null;
		$checksum = \is_array($platform) ? ($platform['checksum'] ?? null) : null;
		if (!\is_string($checksum) || 1 !== preg_match('/^[a-f0-9]{64}$/D', $checksum)) {
			throw new \RuntimeException('The manifest of Claude Code '.$version.' has no checksum for linux-x64.');
		}

		return $checksum;
	}

	public function testedVersion(): string
	{
		return '2.1.289';
	}

	public function imageInstructions(string $version, string $checksum): string
	{
		$url = self::RELEASES.'/'.$version.'/linux-x64/claude';

		return implode("\n", [
			'# Claude Code '.$version.', checked against its release checksum (Providers context)',
			'RUN curl -fsSL -o /usr/local/bin/claude '.$url.' \\',
			' && echo "'.$checksum.'  /usr/local/bin/claude" | sha256sum -c - \\',
			' && chmod 755 /usr/local/bin/claude',
			'ENV DISABLE_AUTOUPDATER=1',
			'',
		]);
	}

	public function credentialKinds(): array
	{
		return [CredentialKind::SubscriptionToken, CredentialKind::ApiKey];
	}

	public function credentialVariable(CredentialKind $kind): string
	{
		return match ($kind) {
			CredentialKind::SubscriptionToken => 'CLAUDE_CODE_OAUTH_TOKEN',
			CredentialKind::ApiKey => 'ANTHROPIC_API_KEY',
		};
	}

	public function turnFiles(TurnRequest $request): array
	{
		if (!$request->skills) {
			return [];
		}

		return ['.claude-plugin/plugin.json' => (string) json_encode(['name' => 'barney', 'version' => '1.0.0', 'description' => 'Skills written in Barney'], \JSON_PRETTY_PRINT)];
	}

	public function turnCommand(TurnRequest $request, string $model): array
	{
		$command = ['claude', '-p', '--output-format', 'stream-json', '--verbose',
			'--setting-sources', 'project', '--strict-mcp-config', '--permission-mode', 'dontAsk'];
		$tools = implode(',', match ($request->tools) {
			ToolAccess::None => [],
			ToolAccess::ReadOnly => self::READ_ONLY_TOOLS,
		});
		array_push($command, '--tools', $tools, '--allowed-tools', $tools);
		array_push($command, '--model', $model);
		if (null !== $request->sessionId) {
			array_push($command, '--resume', self::session($request->sessionId) ?? throw new \InvalidArgumentException('That is not a Claude Code session.'));
		}
		if ($request->light) {
			// A small task needs none of Claude Code's own system prompt, which would cost thousands
			// of tokens of cache on every call; this one line replaces it.
			array_push($command, '--system-prompt', 'You do one small task and answer with its result only.');
		}
		if (null !== $request->instructionsFile()) {
			array_push($command, '--append-system-prompt-file', $request->instructionsFile());
		}
		if (null !== $request->effort && \in_array($request->effort, $this->effortLevels(), true)) {
			array_push($command, '--effort', $request->effort);
		}
		if ($request->skills) {
			array_push($command, '--plugin-dir', (string) $request->folder);
		}
		// Last, after `--`: a message that starts with a dash is still the message, never an option.
		array_push($command, '--', $request->message);

		return $command;
	}

	/**
	 * The models Claude Code 2.1.289 takes by `--model`, most capable first. Sonnet is the default:
	 * the one Claude Code chose itself when Barney named none (2026-11-27).
	 */
	public function models(): array
	{
		return [
			'claude-fable-5-2' => 'Fable 5.2',
			'claude-opus-5-5' => 'Opus 5.5',
			'claude-sonnet-5-5' => 'Sonnet 5.5',
			'claude-haiku-5-5' => 'Haiku 5.5',
		];
	}

	public function defaultModel(): string
	{
		return 'claude-sonnet-5-5';
	}

	/**
	 * Claude Code's `--effort` levels (2.1.289: low, medium, high, xhigh, max).
	 */
	public function effortLevels(): array
	{
		return ['low', 'medium', 'high', 'xhigh', 'max'];
	}

	public function recommendedEffort(): string
	{
		return 'medium';
	}

	/**
	 * A subscription's five-hour and weekly windows; an API key has only the spending limit set in
	 * Anthropic's console, which Claude Code does not report.
	 */
	public function reportsLimits(CredentialKind $kind): bool
	{
		return CredentialKind::SubscriptionToken === $kind;
	}

	public function lightModel(): string
	{
		return 'haiku';
	}

	public function describeProgress(string $lines): array
	{
		$described = [];
		foreach (explode("\n", $lines) as $line) {
			$event = json_decode(trim($line), true);
			if (!\is_array($event) || 'assistant' !== ($event['type'] ?? null) || !\is_array($event['message'] ?? null)) {
				continue;
			}
			$content = $event['message']['content'] ?? [];
			foreach (\is_array($content) ? $content : [] as $block) {
				if (!\is_array($block)) {
					continue;
				}
				if ('tool_use' === ($block['type'] ?? null) && \is_string($block['name'] ?? null)) {
					$input = \is_array($block['input'] ?? null) ? $block['input'] : [];
					$subject = $input['file_path'] ?? $input['pattern'] ?? $input['skill'] ?? $input['command'] ?? $input['path'] ?? '';
					$described[] = $block['name'].(\is_string($subject) && '' !== $subject ? ' '.mb_substr($subject, 0, 160) : '');
				} elseif ('text' === ($block['type'] ?? null) && \is_string($block['text'] ?? null) && '' !== trim($block['text'])) {
					$described[] = '“'.mb_substr(trim((string) preg_replace('/\s+/', ' ', $block['text'])), 0, 160).'”';
				}
			}
		}

		return $described;
	}

	public function readTurn(string $output, string $model): TurnOutcome
	{
		$reply = '';
		$sessionId = null;
		$failed = true;
		$tokens = [];
		$limits = null;
		$cost = null;
		$refused = false;
		foreach (explode("\n", $output) as $line) {
			$event = json_decode(trim($line), true);
			if (!\is_array($event)) {
				continue;
			}
			$sessionId = self::session($event['session_id'] ?? null) ?? $sessionId;
			if ('rate_limit_event' === ($event['type'] ?? null)) {
				$limits = $this->limits($event['rate_limit_info'] ?? []);
			}
			if ('result' === ($event['type'] ?? null)) {
				$reply = \is_string($event['result'] ?? null) ? $event['result'] : '';
				$failed = true === ($event['is_error'] ?? true);
				$tokens = $this->tokens($event['modelUsage'] ?? []);
				$cost = $this->float($event['total_cost_usd'] ?? null);
				// An expired or revoked token, or a deleted key: the API answered 401.
				$refused = $failed && 401 === ($event['api_error_status'] ?? null);
			}
		}

		return new TurnOutcome($reply, $sessionId, $failed, $tokens, $limits, null === $cost ? null : max(0.0, $cost), $refused);
	}

	/**
	 * @return list<ModelTokens>
	 */
	private function tokens(mixed $usage): array
	{
		$tokens = [];
		foreach (\is_array($usage) ? $usage : [] as $model => $counts) {
			if (!\is_string($model) || !\is_array($counts)) {
				continue;
			}
			$tokens[] = new ModelTokens($model, $this->int($counts['inputTokens'] ?? 0), $this->int($counts['outputTokens'] ?? 0), $this->int($counts['cacheReadInputTokens'] ?? 0), $this->int($counts['cacheCreationInputTokens'] ?? 0));
		}

		return $tokens;
	}

	private function limits(mixed $info): ReportedLimits
	{
		$windows = \is_array($info) && \is_array($info['unifiedWindows'] ?? null) ? $info['unifiedWindows'] : [];
		$weekly = \is_array($windows['seven_day'] ?? null) ? $windows['seven_day'] : [];
		$session = \is_array($windows['five_hour'] ?? null) ? $windows['five_hour'] : [];

		return new ReportedLimits($this->float($weekly['utilization'] ?? null), $this->moment($weekly['resetsAt'] ?? null), $this->float($session['utilization'] ?? null), $this->moment($session['resetsAt'] ?? null));
	}

	private function int(mixed $value): int
	{
		return \is_int($value) ? $value : 0;
	}

	private function float(mixed $value): ?float
	{
		return \is_int($value) || \is_float($value) ? (float) $value : null;
	}

	private function moment(mixed $epoch): ?\DateTimeImmutable
	{
		return \is_int($epoch) ? new \DateTimeImmutable('@'.$epoch)->setTimezone(new \DateTimeZone('UTC')) : null;
	}

	/**
	 * A Claude Code session id (a UUID), or null: what a turn printed is not trusted to name the
	 * session the next turn resumes.
	 */
	private static function session(mixed $id): ?string
	{
		return \is_string($id) && 1 === preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $id) ? $id : null;
	}
}
