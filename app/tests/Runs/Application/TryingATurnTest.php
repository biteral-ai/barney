<?php

declare(strict_types=1);

namespace App\Tests\Runs\Application;

use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentTarget;
use App\Hosts\Application\Command\AddHostCommand;
use App\Instructions\Application\Command\WriteInstructionCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\PreparedTurn;
use App\Providers\Application\Query\ProviderView;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Runs\Application\Command\TryTurnCommand;
use App\Runs\Application\Port\JournalRead;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Environments\Application\StandInContainers;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects a turn's critical path with the container replaced by a stand-in: the agent gets
 * Barney's instructions and skills as files and may only read; the credential travels as the
 * value of one environment variable and never in the command; the limits the provider reports
 * are kept.
 */
final class TryingATurnTest extends KernelTestCase
{
	use FreshDatabase;

	private const string TOKEN = 'sk-ant-oat01-thisisnotarealtokenbutlongenough';

	public function testATurnIsGivenItsInstructionsAndOnlyReads(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$runner = new StandInRunner();
		$container->set(TurnRunner::class, $runner);
		$container->set(ProjectContainers::class, new StandInContainers());
		$manifest = new MockResponse((string) json_encode(['platforms' => ['linux-x64' => ['checksum' => str_repeat('a', 64)]]]));
		$container->set(AgentPrograms::class, new class(new ClaudeCodeProgram(new MockHttpClient($manifest))) implements AgentPrograms {
			public function __construct(private ClaudeCodeProgram $program)
			{
			}

			public function for(ProviderKind $kind): AgentProgram
			{
				return $this->program;
			}
		});
		$commands = $container->get(CommandBus::class);

		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new \App\Providers\Application\Command\ConfigureProviderCommand('claude', 'claude-code', '2.1.289'));
		$commands->dispatch(new SetProviderCredentialCommand('claude', 'subscription-token', self::TOKEN));
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		$commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$commands->dispatch(new CloneRepositoryCommand('litmind'));
		$commands->dispatch(new WriteInstructionCommand('global', 'rule', 'no-production', 'Never touch production.'));
		$commands->dispatch(new WriteInstructionCommand('litmind', 'skill', 'deploy', 'Run make deploy.', 'How to deploy'));

		$outcome = $commands->dispatch(new TryTurnCommand('litmind', 'Why does the feed fail?'));

		self::assertInstanceOf(TurnOutcome::class, $outcome);
		self::assertSame('Because.', $outcome->reply);
		self::assertNotNull($runner->files);
		$files = $runner->files->files;
		self::assertStringContainsString('Never touch production.', $files['instructions.md'] ?? '');
		self::assertStringContainsString('Run make deploy.', $files['plugin/skills/deploy/SKILL.md'] ?? '');

		$turn = $runner->turn;
		self::assertNotNull($turn);
		$at = array_search('--tools', $turn->command, true);
		self::assertIsInt($at);
		$tools = $turn->command[$at + 1];
		self::assertSame('Read,Grep,Glob,Skill', $tools, 'A tried turn may only read');
		self::assertNotContains(self::TOKEN, $turn->command, 'The credential must never be in the command');
		self::assertSame('CLAUDE_CODE_OAUTH_TOKEN', $turn->credentialVariable);
		self::assertSame(self::TOKEN, $turn->credential);

		$provider = $container->get(QueryBus::class)->ask(new FindProviderQuery('claude'), ProviderView::class);
		self::assertSame(0.68, $provider->weeklyUtilization);
	}
}

/**
 * A container that records what a turn would get and answers like Claude Code.
 */
final class StandInRunner implements TurnRunner
{
	public ?TurnFiles $files = null;

	public ?PreparedTurn $turn = null;

	public string $answer = '{"type":"rate_limit_event","rate_limit_info":{"unifiedWindows":{"seven_day":{"utilization":0.68,"resetsAt":1795903200}}}}'."\n".'{"type":"assistant","message":{"content":[{"type":"tool_use","name":"Read","input":{"file_path":"README.md"}}]}}'."\n".'{"type":"result","is_error":false,"result":"Because.","session_id":"s-1","modelUsage":{"claude-opus-5-5":{"inputTokens":10,"outputTokens":20,"cacheReadInputTokens":30,"cacheCreationInputTokens":40}}}'."\n";

	/** What the naming of a job answers (runs whose id starts with `title-`). */
	public string $titleAnswer = '{"type":"result","is_error":false,"result":"Feed fails without a city","session_id":"s-title","modelUsage":{"claude-haiku-4-5":{"inputTokens":5,"outputTokens":3,"cacheReadInputTokens":0,"cacheCreationInputTokens":0}}}'."\n";

	/** @var array<string, PreparedTurn> every run started, by its id */
	public array $started = [];

	/** @var list<string> */
	public array $cleaned = [];

	public function folder(string $turnId): string
	{
		return '/barney/turns/'.$turnId;
	}

	public function start(EnvironmentTarget $target, string $turnId, TurnFiles $files, PreparedTurn $turn): void
	{
		$this->started[$turnId] = $turn;
		if (str_starts_with($turnId, 'title-')) {
			return;
		}
		$this->files = $files;
		$this->turn = $turn;
	}

	public function read(EnvironmentTarget $target, string $turnId, int $from): JournalRead
	{
		return new JournalRead(substr(str_starts_with($turnId, 'title-') ? $this->titleAnswer : $this->answer, $from), 0);
	}

	public function clean(EnvironmentTarget $target, string $turnId): void
	{
		$this->cleaned[] = $turnId;
	}
}
