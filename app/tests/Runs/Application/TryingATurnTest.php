<?php

declare(strict_types=1);

namespace App\Tests\Runs\Application;

use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Instructions\Application\Command\WriteInstructionCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\ProviderView;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Providers\Infrastructure\Opencode\OpencodeGoogleProgram;
use App\Runs\Application\Command\TryTurnCommand;
use App\Runs\Application\Port\TurnRunner;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Providers\Infrastructure\OpencodeGoogleProgramTest;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\StandInRunner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects a turn's critical path with the container replaced by a stand-in, for each program: the
 * agent gets Barney's instructions and skills as files and may only read; the credential travels
 * as the value of one environment variable and never in the command, and only a kind the program
 * can be paid with is taken; the limits the provider reports are kept.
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
		self::assertStringContainsString('Run make deploy.', $files['skills/deploy/SKILL.md'] ?? '');
		self::assertArrayHasKey('.claude-plugin/plugin.json', $files, 'Claude Code finds the skills as a plugin');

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

	public function testAGeminiTurnThroughOpencodeIsGivenTheSameAndOnlyReads(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$runner = new StandInRunner();
		$runner->answer = '{"type":"step_start","sessionID":"ses_A1b2C3d4E5","part":{"type":"step-start"}}'."\n".'{"type":"text","sessionID":"ses_A1b2C3d4E5","part":{"type":"text","text":"Because."}}'."\n".'{"type":"step_finish","sessionID":"ses_A1b2C3d4E5","part":{"type":"step-finish","reason":"stop","tokens":{"input":10,"output":20,"reasoning":5,"cache":{"read":30,"write":0}}}}'."\n";
		$container->set(TurnRunner::class, $runner);
		$container->set(ProjectContainers::class, new StandInContainers());
		$release = new MockResponse((string) json_encode(['assets' => [['name' => OpencodeGoogleProgram::ASSET, 'digest' => 'sha256:'.str_repeat('a', 64)]]]));
		$container->set(AgentPrograms::class, new class(new OpencodeGoogleProgram(new MockHttpClient($release))) implements AgentPrograms {
			public function __construct(private OpencodeGoogleProgram $program)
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
		$commands->dispatch(new \App\Providers\Application\Command\ConfigureProviderCommand('gemini', 'opencode-google', '1.19.6'));
		try {
			$commands->dispatch(new SetProviderCredentialCommand('gemini', 'subscription-token', self::TOKEN));
			self::fail('A subscription token is refused: opencode is paid for Gemini with an API key only');
		} catch (\InvalidArgumentException) {
		}
		$commands->dispatch(new SetProviderCredentialCommand('gemini', 'api-key', self::TOKEN));
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'gemini'));
		$commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$commands->dispatch(new CloneRepositoryCommand('litmind'));
		$commands->dispatch(new WriteInstructionCommand('global', 'rule', 'no-production', 'Never touch production.'));
		$commands->dispatch(new WriteInstructionCommand('litmind', 'skill', 'deploy', 'Run make deploy.', 'How to deploy'));

		$outcome = $commands->dispatch(new TryTurnCommand('litmind', 'Why does the feed fail?'));

		self::assertInstanceOf(TurnOutcome::class, $outcome);
		self::assertFalse($outcome->failed);
		self::assertSame('Because.', $outcome->reply);
		self::assertSame('gemini-4-neon', $outcome->tokens[0]->model ?? null);
		self::assertNotNull($runner->files);
		$files = $runner->files->files;
		self::assertStringContainsString('Never touch production.', $files['instructions.md'] ?? '');
		self::assertStringContainsString('Run make deploy.', $files['skills/deploy/SKILL.md'] ?? '');
		self::assertArrayNotHasKey('.claude-plugin/plugin.json', $files);

		$turn = $runner->turn;
		self::assertNotNull($turn);
		self::assertContains('google/gemini-4-neon', $turn->command);
		$permissions = OpencodeGoogleProgramTest::agentOf($turn->command)['permission'] ?? null;
		self::assertIsArray($permissions);
		self::assertSame('deny', $permissions['*'] ?? null, 'A tried turn may only read');
		self::assertArrayNotHasKey('edit', $permissions);
		self::assertArrayNotHasKey('bash', $permissions);
		foreach ($turn->command as $argument) {
			self::assertStringNotContainsString(self::TOKEN, $argument, 'The credential must never be in the command');
		}
		self::assertSame('GEMINI_API_KEY', $turn->credentialVariable);
		self::assertSame(self::TOKEN, $turn->credential);
	}
}
