<?php

declare(strict_types=1);

namespace App\Tests\Providers\Infrastructure;

use App\Providers\Application\Port\CredentialRefusedByProvider;
use App\Providers\Application\Port\ToolAccess;
use App\Providers\Application\Port\TurnRequest;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\ProviderModel;
use App\Providers\Infrastructure\Opencode\OpencodeGoogleProgram;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects how Barney drives Gemini through opencode: a read-only turn can read and nothing more,
 * whatever the repository configures (Barney's configuration comes last, denying first), the image
 * refuses a binary that is not the pinned release, and the tokens of a turn are read correctly
 * (they are the ledger), and the account's Gemini models are listed with the key in a header,
 * never in the address.
 */
final class OpencodeGoogleProgramTest extends TestCase
{
	private OpencodeGoogleProgram $program;

	protected function setUp(): void
	{
		$this->program = new OpencodeGoogleProgram(new MockHttpClient());
	}

	public function testAReadOnlyTurnDeniesEverythingButReadingOnTheAgentAndAtTheTop(): void
	{
		$command = $this->program->turnCommand(new TurnRequest('Why does the feed fail?', 'ses_A1b2C3d4E5', ToolAccess::ReadOnly, '/barney/turns/t', true, true), 'gemini-4-neon');

		self::assertSame(['env'], \array_slice($command, 0, 1));
		self::assertSame(['opencode', 'run', '--format', 'json', '--agent', 'barney', '--model', 'google/gemini-4-neon', '--session', 'ses_A1b2C3d4E5', '--', 'Why does the feed fail?'], \array_slice($command, 2));
		$configuration = self::configurationOf($command);
		$expected = ['*' => 'deny', 'read' => 'allow', 'glob' => 'allow', 'grep' => 'allow', 'list' => 'allow', 'skill' => 'allow', 'external_directory' => ['*' => 'deny', '/barney/turns/t/*' => 'allow']];
		self::assertSame($expected, $configuration['permission']);
		self::assertSame($expected, self::agentOf($command)['permission'], 'The agent the turn runs as cannot be widened by the repository');
		self::assertSame('*', array_key_first($expected), 'Denying comes first: opencode keeps the last rule that matches');
		self::assertSame(['/barney/turns/t/instructions.md'], $configuration['instructions']);
		self::assertSame(['paths' => ['/barney/turns/t/skills']], $configuration['skills']);
		self::assertFalse($configuration['autoupdate']);
		self::assertArrayNotHasKey('prompt', self::agentOf($command), 'A turn keeps the program\'s own system prompt');
	}

	public function testAJobIsNamedWithTheLightestModelNoToolsAndAOneLinePrompt(): void
	{
		$command = $this->program->turnCommand(new TurnRequest('Name this job', light: true), $this->program->lightModel());

		self::assertContains('google/gemini-3.5-flash-lite', $command);
		self::assertNotContains('--session', $command);
		self::assertSame(['*' => 'deny', 'external_directory' => 'deny'], self::agentOf($command)['permission']);
		self::assertSame('You do one small task and answer with its result only.', self::agentOf($command)['prompt']);
		self::assertArrayNotHasKey('instructions', self::configurationOf($command));
	}

	public function testAProviderWithNoModelRunsGemini4NeonAndAMessageLikeAFlagStaysTheMessage(): void
	{
		$command = $this->program->turnCommand(new TurnRequest('--help'), 'gemini-4-neon');

		self::assertContains('google/gemini-4-neon', $command);
		self::assertSame(['--', '--help'], \array_slice($command, -2));
	}

	public function testItIsPaidWithAnApiKeyOnly(): void
	{
		self::assertSame([CredentialKind::ApiKey], $this->program->credentialKinds());
		self::assertSame('GEMINI_API_KEY', $this->program->credentialVariable(CredentialKind::ApiKey));
		$this->expectException(\InvalidArgumentException::class);
		$this->program->credentialVariable(CredentialKind::SubscriptionToken);
	}

	public function testTheChecksumIsTheReleasesDigestForTheBaselineBuildAndTheImageChecksIt(): void
	{
		$release = ['assets' => [
			['name' => 'opencode-linux-x64.tar.gz', 'digest' => 'sha256:'.str_repeat('b', 64)],
			['name' => 'opencode-linux-x64-baseline.tar.gz', 'digest' => 'sha256:'.str_repeat('a', 64)],
		]];
		$program = new OpencodeGoogleProgram(new MockHttpClient(new MockResponse((string) json_encode($release))));
		self::assertSame(str_repeat('a', 64), $program->releaseChecksum('1.19.6'));

		$lines = $this->program->imageInstructions('1.19.6', str_repeat('a', 64));
		self::assertStringContainsString('/download/v1.19.6/opencode-linux-x64-baseline.tar.gz', $lines);
		self::assertStringContainsString(str_repeat('a', 64).'  /tmp/opencode.tar.gz" | sha256sum -c -', $lines);
		self::assertStringContainsString('OPENCODE_DISABLE_AUTOUPDATE=1', $lines);
	}

	public function testAReleaseWithoutADigestIsRefused(): void
	{
		$program = new OpencodeGoogleProgram(new MockHttpClient(new MockResponse((string) json_encode(['assets' => [['name' => 'opencode-linux-x64-baseline.tar.gz', 'digest' => null]]]))));

		$this->expectException(\RuntimeException::class);
		$program->releaseChecksum('1.19.6');
	}

	public function testATurnsReplyAndTokensAreRead(): void
	{
		$output = implode("\n", [
			'{"type":"step_start","sessionID":"ses_42aBcDeFgH","part":{"type":"step-start"}}',
			'{"type":"text","sessionID":"ses_42aBcDeFgH","part":{"type":"text","text":"Let me look."}}',
			'{"type":"tool_use","sessionID":"ses_42aBcDeFgH","part":{"type":"tool","tool":"read","state":{"status":"completed","input":{"filePath":"src/Feed.php"}}}}',
			'{"type":"step_finish","sessionID":"ses_42aBcDeFgH","part":{"type":"step-finish","reason":"tool-calls","cost":0.0125,"tokens":{"input":1200,"output":40,"reasoning":300,"cache":{"read":0,"write":0}}}}',
			'{"type":"step_start","sessionID":"ses_42aBcDeFgH","part":{"type":"step-start"}}',
			'{"type":"text","sessionID":"ses_42aBcDeFgH","part":{"type":"text","text":"The author has no city."}}',
			'{"type":"step_finish","sessionID":"ses_42aBcDeFgH","part":{"type":"step-finish","reason":"stop","cost":0.0031,"tokens":{"input":90,"output":20,"reasoning":10,"cache":{"read":1200,"write":5}}}}',
		]);

		$outcome = $this->program->readTurn($output, 'gemini-4-neon');

		self::assertFalse($outcome->failed);
		self::assertSame('The author has no city.', $outcome->reply, 'The reply is the last step\'s text');
		self::assertSame('ses_42aBcDeFgH', $outcome->sessionId);
		self::assertCount(1, $outcome->tokens);
		self::assertSame('gemini-4-neon', $outcome->tokens[0]->model);
		self::assertEqualsWithDelta(0.0156, $outcome->cost, 1e-9, 'every step\'s cost');
		self::assertSame([1290, 370, 1200, 5], [$outcome->tokens[0]->input, $outcome->tokens[0]->output, $outcome->tokens[0]->cacheRead, $outcome->tokens[0]->cacheWrite], 'Reasoning is billed as output');
		self::assertNull($outcome->limits);
		self::assertSame(['“Let me look.”', 'Read src/Feed.php'], $this->program->describeProgress(implode("\n", \array_slice(explode("\n", $output), 1, 2))));
	}

	public function testATurnWithAnErrorOrWithoutAFinishIsAFailure(): void
	{
		self::assertTrue($this->program->readTurn("not json\n", 'gemini-4-neon')->failed);
		self::assertTrue($this->program->readTurn(implode("\n", [
			'{"type":"step_finish","sessionID":"s","part":{"type":"step-finish","reason":"stop","tokens":{"input":1,"output":1,"reasoning":0,"cache":{"read":0,"write":0}}}}',
			'{"type":"error","sessionID":"s","error":{"name":"APIError","data":{"message":"quota"}}}',
		]), 'gemini-4-neon')->failed);
	}

	/**
	 * The opencode configuration a turn's command carries (also read by TryingATurnTest).
	 *
	 * @param list<string> $command
	 *
	 * @return array<mixed>
	 */
	public static function configurationOf(array $command): array
	{
		self::assertStringStartsWith('OPENCODE_CONFIG_CONTENT=', $command[1]);
		$configuration = json_decode(substr($command[1], \strlen('OPENCODE_CONFIG_CONTENT=')), true, 512, \JSON_THROW_ON_ERROR);
		self::assertIsArray($configuration);

		return $configuration;
	}

	/**
	 * The definition of the agent the turn runs as.
	 *
	 * @param list<string> $command
	 *
	 * @return array<mixed>
	 */
	public static function agentOf(array $command): array
	{
		$agents = self::configurationOf($command)['agent'] ?? null;
		self::assertIsArray($agents);
		$agent = $agents[OpencodeGoogleProgram::AGENT] ?? null;
		self::assertIsArray($agent);

		return $agent;
	}

	public function testTheGeminiModelsThatWriteAreListedTheNewestStableOfEachFamilyCurrent(): void
	{
		$asked = [];
		$program = new OpencodeGoogleProgram(new MockHttpClient(static function (string $method, string $url, array $options) use (&$asked): MockResponse {
			$headers = $options['normalized_headers'] ?? [];
			\assert(\is_array($headers));
			$asked[] = ['url' => $url, 'headers' => $headers];

			return new MockResponse((string) json_encode(['models' => [
				['name' => 'models/gemini-3.5-flash-lite', 'displayName' => 'Gemini 3.5 Flash Lite', 'inputTokenLimit' => 1048576, 'supportedGenerationMethods' => ['generateContent']],
				['name' => 'models/gemini-4-neon', 'displayName' => 'Gemini 4 Neon', 'inputTokenLimit' => 2097152, 'supportedGenerationMethods' => ['generateContent', 'countTokens']],
				['name' => 'models/gemini-4-neon-preview-11-2026', 'displayName' => 'Gemini 4 Neon Preview', 'supportedGenerationMethods' => ['generateContent']],
				['name' => 'models/gemini-3-neon', 'displayName' => 'Gemini 3 Neon', 'supportedGenerationMethods' => ['generateContent']],
				['name' => 'models/text-embedding-5', 'displayName' => 'Embedding', 'supportedGenerationMethods' => ['embedContent']],
				['name' => 'models/gemini-embedding-2', 'displayName' => 'Gemini Embedding', 'supportedGenerationMethods' => ['embedContent']],
			]]));
		}));

		$models = $program->listModels(CredentialKind::ApiKey, 'AIzaSyThisIsNotARealKeyButLongEnough');

		self::assertSame(['gemini-4-neon', 'gemini-4-neon-preview-11-2026', 'gemini-3.5-flash-lite', 'gemini-3-neon'], array_map(static fn (ProviderModel $model): string => $model->id, $models), 'Only what writes, newest version first');
		self::assertSame([true, false, true, false], array_map(static fn (ProviderModel $model): bool => $model->current, $models), 'A preview is never current; an older version of a family is not');
		self::assertSame(2097152, $models[0]->contextWindow);
		self::assertStringNotContainsString('AIzaSy', $asked[0]['url'], 'The key is never in the address');
		self::assertSame(['x-goog-api-key: AIzaSyThisIsNotARealKeyButLongEnough'], $asked[0]['headers']['x-goog-api-key'] ?? null);
	}

	public function testAKeyGoogleRefusesIsTold(): void
	{
		$program = new OpencodeGoogleProgram(new MockHttpClient(new MockResponse('{"error":{"code":400,"status":"INVALID_ARGUMENT"}}', ['http_code' => 400])));

		$this->expectException(CredentialRefusedByProvider::class);
		$program->listModels(CredentialKind::ApiKey, 'AIzaSyThisIsNotARealKeyButLongEnough');
	}

	public function testAProviderThatCannotBeReachedIsAFailureNotARefusal(): void
	{
		$program = new OpencodeGoogleProgram(new MockHttpClient(new MockResponse('', ['error' => 'Connection timed out'])));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('could not be read');
		$program->listModels(CredentialKind::ApiKey, 'AIzaSyThisIsNotARealKeyButLongEnough');
	}
}
