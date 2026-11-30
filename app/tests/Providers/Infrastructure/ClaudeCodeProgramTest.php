<?php

declare(strict_types=1);

namespace App\Tests\Providers\Infrastructure;

use App\Providers\Application\Port\CredentialRefusedByProvider;
use App\Providers\Application\Port\ToolAccess;
use App\Providers\Application\Port\TurnRequest;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\ProviderModel;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects how Barney drives Claude Code: a turn gets exactly the tools it allows and nothing from
 * the host user's own setup, the image refuses a binary that is not the pinned release, and the
 * tokens and limits of a turn are read correctly (they are the ledger), and the account's models
 * are listed from Anthropic with each kind of credential as Claude Code sends it, the newest of
 * each family current and only ids fit for the command line kept.
 */
final class ClaudeCodeProgramTest extends TestCase
{
	private ClaudeCodeProgram $program;

	protected function setUp(): void
	{
		$this->program = new ClaudeCodeProgram(new MockHttpClient());
	}

	public function testATurnGetsOnlyItsToolsAndTheRepositorysOwnSettings(): void
	{
		$command = $this->program->turnCommand(new TurnRequest('Why does the feed fail?', '0f8b6a2e-1c3d-4e5f-8a9b-0c1d2e3f4a5b', ToolAccess::ReadOnly, '/barney/turns/t', true, true), 'claude-sonnet-5-5');

		self::assertSame('claude', $command[0]);
		foreach ([['--tools', 'Read,Grep,Glob,Skill'], ['--allowed-tools', 'Read,Grep,Glob,Skill'], ['--permission-mode', 'dontAsk'], ['--setting-sources', 'project'], ['--resume', '0f8b6a2e-1c3d-4e5f-8a9b-0c1d2e3f4a5b'], ['--append-system-prompt-file', '/barney/turns/t/instructions.md'], ['--plugin-dir', '/barney/turns/t']] as [$flag, $value]) {
			$at = array_search($flag, $command, true);
			self::assertIsInt($at, $flag.' must be given');
			self::assertSame($value, $command[$at + 1], $flag);
		}
		self::assertContains('--strict-mcp-config', $command);
		self::assertNotContains('--system-prompt', $command, 'A turn keeps the program\'s own system prompt');
	}

	public function testTheSkillsReachClaudeCodeAsAPluginOnlyWhenThereAreSome(): void
	{
		$files = $this->program->turnFiles(new TurnRequest('Why?', null, ToolAccess::ReadOnly, '/barney/turns/t', false, true));
		self::assertSame(['.claude-plugin/plugin.json'], array_keys($files), 'The turn\'s folder is the plugin; its skills/ are the skills');

		self::assertSame([], $this->program->turnFiles(new TurnRequest('Why?', null, ToolAccess::ReadOnly, '/barney/turns/t')));
		self::assertNotContains('--plugin-dir', $this->program->turnCommand(new TurnRequest('Why?', null, ToolAccess::ReadOnly, '/barney/turns/t'), 'claude-sonnet-5-5'));
	}

	public function testAJobIsNamedWithTheLightestModelAndNoToolsAndAOneLinePrompt(): void
	{
		$command = $this->program->turnCommand(new TurnRequest('Name this job', light: true), $this->program->lightModel());

		foreach ([['--model', 'haiku'], ['--tools', ''], ['--system-prompt', 'You do one small task and answer with its result only.']] as [$flag, $value]) {
			$at = array_search($flag, $command, true);
			self::assertIsInt($at, $flag.' must be given');
			self::assertSame($value, $command[$at + 1], $flag);
		}
		self::assertNotContains('--resume', $command);
	}

	public function testATurnRunsAtTheEffortAskedOnlyWhenTheProgramKnowsIt(): void
	{
		$command = $this->program->turnCommand(new TurnRequest('Why?', null, ToolAccess::ReadOnly, effort: 'high'), 'claude-sonnet-5-5');
		$at = array_search('--effort', $command, true);
		self::assertIsInt($at);
		self::assertSame('high', $command[$at + 1]);

		self::assertNotContains('--effort', $this->program->turnCommand(new TurnRequest('Why?', null, ToolAccess::ReadOnly), 'claude-sonnet-5-5'), 'No effort asked: the program\'s own');
		self::assertNotContains('--effort', $this->program->turnCommand(new TurnRequest('Why?', null, ToolAccess::ReadOnly, effort: 'extreme'), 'claude-sonnet-5-5'), 'A level the program does not know is never passed on');
		self::assertContains($this->program->recommendedEffort(), $this->program->effortLevels());
	}

	public function testTheImageChecksTheBinaryAgainstThePinnedChecksum(): void
	{
		$lines = $this->program->imageInstructions('2.1.289', str_repeat('a', 64));

		self::assertStringContainsString('/2.1.289/linux-x64/claude', $lines);
		self::assertStringContainsString(str_repeat('a', 64).'  /usr/local/bin/claude" | sha256sum -c -', $lines);
		self::assertStringContainsString('DISABLE_AUTOUPDATER=1', $lines);
	}

	public function testATurnsTokensCostAndLimitsAreRead(): void
	{
		$output = implode("\n", [
			'{"type":"system","subtype":"init","session_id":"6f1e2d3c-4b5a-4987-8a6b-5c4d3e2f1a0b"}',
			'{"type":"rate_limit_event","rate_limit_info":{"unifiedWindows":{"seven_day":{"utilization":0.68,"resetsAt":1795903200}}},"session_id":"6f1e2d3c-4b5a-4987-8a6b-5c4d3e2f1a0b"}',
			'{"type":"result","subtype":"success","is_error":false,"result":"The author has no city.","session_id":"6f1e2d3c-4b5a-4987-8a6b-5c4d3e2f1a0b","total_cost_usd":0.0412,"modelUsage":{"claude-opus-5-5":{"inputTokens":18,"outputTokens":631,"cacheReadInputTokens":20000,"cacheCreationInputTokens":3434}}}',
		]);

		$outcome = $this->program->readTurn($output, 'claude-sonnet-5-5');

		self::assertFalse($outcome->failed);
		self::assertSame('The author has no city.', $outcome->reply);
		self::assertSame('6f1e2d3c-4b5a-4987-8a6b-5c4d3e2f1a0b', $outcome->sessionId);
		self::assertSame(18 + 631 + 20000 + 3434, $outcome->totalTokens());
		self::assertNotNull($outcome->limits);
		self::assertSame(0.68, $outcome->limits->weeklyUtilization);
		self::assertSame('2026-11-28 22:00', $outcome->limits->weeklyResetsAt?->format('Y-m-d H:i'));
		self::assertSame(0.0412, $outcome->cost);
	}

	public function testOnlyASubscriptionHasLimitsOverTime(): void
	{
		self::assertTrue($this->program->reportsLimits(CredentialKind::SubscriptionToken));
		self::assertFalse($this->program->reportsLimits(CredentialKind::ApiKey), 'an API key is paid per token: its spending is shown instead');
	}

	public function testAMessageIsNeverReadAsAnOptionNorAPrintedSessionTrusted(): void
	{
		$command = $this->program->turnCommand(new TurnRequest('--dangerously-skip-permissions', null, ToolAccess::ReadOnly), 'claude-sonnet-5-5');
		self::assertSame(['--', '--dangerously-skip-permissions'], \array_slice($command, -2), 'After --, the message stays the message');

		$outcome = $this->program->readTurn('{"type":"result","is_error":false,"result":"Done.","session_id":"--plugin-dir /tmp/evil"}'."\n", 'claude-sonnet-5-5');
		self::assertNull($outcome->sessionId, 'Only a real session id is kept for the next turn to resume');
		$this->expectException(\InvalidArgumentException::class);
		$this->program->turnCommand(new TurnRequest('Why?', '--plugin-dir /tmp/evil'), 'claude-sonnet-5-5');
	}

	public function testATurnWithoutAResultIsAFailure(): void
	{
		self::assertTrue($this->program->readTurn("not json\n", 'claude-sonnet-5-5')->failed);
	}

	public function testTheAccountsModelsAreListedTheNewestOfEachFamilyCurrent(): void
	{
		$asked = [];
		$program = new ClaudeCodeProgram(new MockHttpClient(static function (string $method, string $url, array $options) use (&$asked): MockResponse {
			$headers = $options['normalized_headers'] ?? [];
			\assert(\is_array($headers));
			$asked[] = $headers;

			return new MockResponse((string) json_encode(['data' => [
				['id' => 'claude-haiku-4-5', 'display_name' => 'Claude Haiku 4.5', 'created_at' => '2025-10-01T00:00:00Z', 'max_input_tokens' => 200000, 'capabilities' => ['image_input' => ['supported' => true], 'effort' => ['supported' => false]]],
				['id' => 'claude-opus-5-5', 'display_name' => 'Claude Opus 5.5', 'created_at' => '2026-10-01T00:00:00Z', 'max_input_tokens' => 1000000, 'capabilities' => ['image_input' => ['supported' => true], 'effort' => ['supported' => true, 'low' => ['supported' => true], 'medium' => ['supported' => true], 'high' => ['supported' => true], 'xhigh' => ['supported' => true], 'max' => ['supported' => true]]]],
				['id' => 'claude-opus-4-6', 'display_name' => 'Claude Opus 4.6', 'created_at' => '2026-02-01T00:00:00Z', 'max_input_tokens' => 1000000, 'capabilities' => ['image_input' => ['supported' => true], 'effort' => ['supported' => true, 'low' => ['supported' => true], 'medium' => ['supported' => true], 'high' => ['supported' => true], 'xhigh' => ['supported' => false], 'max' => ['supported' => true]]]],
				['id' => 'claude-haiku-5-5', 'display_name' => 'Claude Haiku 5.5', 'created_at' => '2026-11-01T00:00:00Z'],
				['id' => 'claude-opus-5-5; rm -rf /', 'display_name' => 'Not a model', 'created_at' => '2026-12-01T00:00:00Z'],
			], 'has_more' => false, 'last_id' => 'claude-haiku-5-5']));
		}));

		$models = $program->listModels(CredentialKind::SubscriptionToken, 'sk-ant-oat01-thisisnotarealtokenbutlongenough');

		self::assertSame(['claude-opus-5-5', 'claude-opus-4-6', 'claude-haiku-5-5', 'claude-haiku-4-5'], array_map(static fn (ProviderModel $model): string => $model->id, $models), 'Most capable family first, newest first; an id unfit for a command line is left out');
		self::assertSame([true, false, true, false], array_map(static fn (ProviderModel $model): bool => $model->current, $models), 'The newest of each family is current');
		self::assertSame('Opus 5.5', $models[0]->name);
		self::assertSame(1000000, $models[0]->contextWindow);
		self::assertTrue($models[0]->images);
		self::assertSame(['low', 'medium', 'high', 'max'], $models[1]->effortLevels, 'Only the levels the model accepts');
		self::assertSame([], $models[3]->effortLevels, 'A model without effort takes none');
		self::assertNull($models[2]->effortLevels, 'Not said: unknown, not none');
		self::assertNull($models[2]->images);
		self::assertSame(['Authorization: Bearer sk-ant-oat01-thisisnotarealtokenbutlongenough'], $asked[0]['authorization'] ?? null, 'A subscription token goes as Claude Code sends it');
		self::assertSame(['anthropic-beta: oauth-2025-04-20'], $asked[0]['anthropic-beta'] ?? null);
		self::assertArrayNotHasKey('x-api-key', $asked[0]);
	}

	public function testAnApiKeyGoesInItsHeaderAndARefusalIsTold(): void
	{
		$asked = [];
		$program = new ClaudeCodeProgram(new MockHttpClient(static function (string $method, string $url, array $options) use (&$asked): MockResponse {
			$headers = $options['normalized_headers'] ?? [];
			\assert(\is_array($headers));
			$asked[] = $headers;

			return new MockResponse('{"type":"error","error":{"type":"authentication_error"}}', ['http_code' => 401]);
		}));

		try {
			$program->listModels(CredentialKind::ApiKey, 'sk-ant-api03-thisisnotarealkeybutlongenough');
			self::fail('A refused key must be told');
		} catch (CredentialRefusedByProvider $refused) {
			self::assertStringNotContainsString('thisisnotarealkey', $refused->getMessage(), 'The message never holds the key');
		}
		self::assertSame(['x-api-key: sk-ant-api03-thisisnotarealkeybutlongenough'], $asked[0]['x-api-key'] ?? null);
		self::assertArrayNotHasKey('authorization', $asked[0]);
	}

	public function testAListingOverSeveralPagesIsReadToItsEnd(): void
	{
		$pages = [
			['data' => [['id' => 'claude-opus-5-5', 'display_name' => 'Claude Opus 5.5', 'created_at' => '2026-10-01T00:00:00Z']], 'has_more' => true, 'last_id' => 'claude-opus-5-5'],
			['data' => [['id' => 'claude-sonnet-5-5', 'display_name' => 'Claude Sonnet 5.5', 'created_at' => '2026-10-01T00:00:00Z']], 'has_more' => false, 'last_id' => 'claude-sonnet-5-5'],
		];
		$after = [];
		$program = new ClaudeCodeProgram(new MockHttpClient(static function (string $method, string $url) use (&$pages, &$after): MockResponse {
			parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
			$after[] = $query['after_id'] ?? null;

			return new MockResponse((string) json_encode(array_shift($pages)));
		}));

		self::assertCount(2, $program->listModels(CredentialKind::ApiKey, 'sk-ant-api03-thisisnotarealkeybutlongenough'));
		self::assertSame([null, 'claude-opus-5-5'], $after);
	}
}
