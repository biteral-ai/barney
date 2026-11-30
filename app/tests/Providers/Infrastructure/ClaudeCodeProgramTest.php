<?php

declare(strict_types=1);

namespace App\Tests\Providers\Infrastructure;

use App\Providers\Application\Port\ToolAccess;
use App\Providers\Application\Port\TurnRequest;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Protects how Barney drives Claude Code: a turn gets exactly the tools it allows and nothing from
 * the host user's own setup, the image refuses a binary that is not the pinned release, and the
 * tokens and limits of a turn are read correctly (they are the ledger).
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
}
