<?php

declare(strict_types=1);

namespace App\Tests\Providers\Infrastructure;

use App\Providers\Application\Port\ToolAccess;
use App\Providers\Application\Port\TurnRequest;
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
		$command = $this->program->turnCommand(new TurnRequest('Why does the feed fail?', 'session-1', ToolAccess::ReadOnly, '/barney/turns/t', true, true), null);

		self::assertSame('claude', $command[0]);
		foreach ([['--tools', 'Read,Grep,Glob,Skill'], ['--allowed-tools', 'Read,Grep,Glob,Skill'], ['--permission-mode', 'dontAsk'], ['--setting-sources', 'project'], ['--resume', 'session-1'], ['--append-system-prompt-file', '/barney/turns/t/instructions.md'], ['--plugin-dir', '/barney/turns/t']] as [$flag, $value]) {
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
		self::assertNotContains('--plugin-dir', $this->program->turnCommand(new TurnRequest('Why?', null, ToolAccess::ReadOnly, '/barney/turns/t'), null));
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
		$command = $this->program->turnCommand(new TurnRequest('Why?', null, ToolAccess::ReadOnly, effort: 'high'), null);
		$at = array_search('--effort', $command, true);
		self::assertIsInt($at);
		self::assertSame('high', $command[$at + 1]);

		self::assertNotContains('--effort', $this->program->turnCommand(new TurnRequest('Why?', null, ToolAccess::ReadOnly), null), 'No effort asked: the program\'s own');
		self::assertNotContains('--effort', $this->program->turnCommand(new TurnRequest('Why?', null, ToolAccess::ReadOnly, effort: 'extreme'), null), 'A level the program does not know is never passed on');
		self::assertContains($this->program->recommendedEffort(), $this->program->effortLevels());
	}

	public function testTheImageChecksTheBinaryAgainstThePinnedChecksum(): void
	{
		$lines = $this->program->imageInstructions('2.1.289', str_repeat('a', 64));

		self::assertStringContainsString('/2.1.289/linux-x64/claude', $lines);
		self::assertStringContainsString(str_repeat('a', 64).'  /usr/local/bin/claude" | sha256sum -c -', $lines);
		self::assertStringContainsString('DISABLE_AUTOUPDATER=1', $lines);
	}

	public function testATurnsTokensAndLimitsAreRead(): void
	{
		$output = implode("\n", [
			'{"type":"system","subtype":"init","session_id":"s-42"}',
			'{"type":"rate_limit_event","rate_limit_info":{"unifiedWindows":{"seven_day":{"utilization":0.68,"resetsAt":1795903200}}},"session_id":"s-42"}',
			'{"type":"result","subtype":"success","is_error":false,"result":"The author has no city.","session_id":"s-42","modelUsage":{"claude-opus-5-5":{"inputTokens":18,"outputTokens":631,"cacheReadInputTokens":20000,"cacheCreationInputTokens":3434}}}',
		]);

		$outcome = $this->program->readTurn($output, null);

		self::assertFalse($outcome->failed);
		self::assertSame('The author has no city.', $outcome->reply);
		self::assertSame('s-42', $outcome->sessionId);
		self::assertSame(18 + 631 + 20000 + 3434, $outcome->totalTokens());
		self::assertNotNull($outcome->limits);
		self::assertSame(0.68, $outcome->limits->weeklyUtilization);
		self::assertSame('2026-11-28 22:00', $outcome->limits->weeklyResetsAt?->format('Y-m-d H:i'));
	}

	public function testATurnWithoutAResultIsAFailure(): void
	{
		self::assertTrue($this->program->readTurn("not json\n", null)->failed);
	}
}
