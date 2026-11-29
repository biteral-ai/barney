<?php

declare(strict_types=1);

namespace App\Tests\Runs\Application;

use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Command\SwitchProviderCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Providers\Application\Command\ConfigureProviderCommand;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Runs\Application\Command\CheckProviderCommand;
use App\Runs\Application\Command\CheckProviderWork;
use App\Runs\Application\Command\CheckProviderWorkHandler;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Application\Query\ProviderCheckQuery;
use App\Runs\Application\Query\ProviderCheckView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Application\Bus\QuickWork;
use App\Shared\Application\Bus\Work;
use App\Shared\Application\Bus\WorkQueue;
use App\Tests\Environments\Application\StandInContainers;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects that a provider's check never runs on the container it replaces: while the project's
 * environment is still being rebuilt with the provider's program, the check starts nothing and comes
 * back later.
 */
final class CheckingAProviderTest extends KernelTestCase
{
	use FreshDatabase;

	public function testACheckWaitsForTheRebuild(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$runner = new StandInRunner();
		$container->set(TurnRunner::class, $runner);
		$container->set(ProjectContainers::class, new StandInContainers());
		$manifest = static fn (): MockResponse => new MockResponse((string) json_encode(['platforms' => ['linux-x64' => ['checksum' => str_repeat('a', 64)]]]));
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
		foreach (['claude', 'claude-2'] as $key) {
			$commands->dispatch(new ConfigureProviderCommand($key, 'claude-code', '2.1.289'));
			$commands->dispatch(new SetProviderCredentialCommand($key, 'subscription-token', 'sk-ant-oat01-thisisnotarealtokenbutlongenough'));
		}
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		$commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$commands->dispatch(new CloneRepositoryCommand('litmind'));

		// From here the work is only recorded: the rebuild stays under way.
		$queue = new RecordedWork();
		$container->set(WorkQueue::class, $queue);
		$commands->dispatch(new SwitchProviderCommand('litmind', 'claude-2'));
		$project = $container->get(QueryBus::class)->ask(new FindProjectByKeyQuery('litmind'), ProjectView::class);
		$commands->dispatch(new CheckProviderCommand('claude-2', $project->id, 'litmind'));
		$check = $queue->queued[1]['work'] ?? null;
		self::assertInstanceOf(CheckProviderWork::class, $check);

		$container->get(CheckProviderWorkHandler::class)($check);

		self::assertSame([], $runner->started, 'Nothing ran on the old container');
		self::assertSame('queued', $container->get(QueryBus::class)->ask(new ProviderCheckQuery('claude-2'), ProviderCheckView::class)->status);
		$again = $queue->queued[2] ?? null;
		self::assertNotNull($again);
		self::assertInstanceOf(CheckProviderWork::class, $again['work']);
		self::assertSame(1, $again['work']->waited);
		self::assertSame(CheckProviderWorkHandler::WAIT, $again['delay']);
	}
}

/**
 * A work queue that keeps what it is given, with its delay, and runs nothing.
 */
final class RecordedWork implements WorkQueue
{
	/** @var list<array{work: Work|QuickWork, delay: int}> */
	public array $queued = [];

	public function queue(Work|QuickWork $work, int $delaySeconds = 0): void
	{
		$this->queued[] = ['work' => $work, 'delay' => $delaySeconds];
	}
}
