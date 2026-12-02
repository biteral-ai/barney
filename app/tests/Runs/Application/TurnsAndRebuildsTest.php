<?php

declare(strict_types=1);

namespace App\Tests\Runs\Application;

use App\Environments\Application\Command\ChooseServicesCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\EnvironmentStepWork;
use App\Environments\Application\Command\StepRunner;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentTarget;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Providers\Application\Query\PreparedTurn;
use App\Runs\Application\Command\TurnStepper;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\Providers;
use App\Tests\Support\RecordedWork;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\StandInRunner;
use App\Tests\Support\Steps;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects what a turn does on an environment that waits to be rebuilt: a change in how services
 * are reached does not keep the agents from answering; an image out of date (its provider's
 * program updated while a turn ran) is rebuilt on the next turn's asking, which waits for it and
 * then starts; a rebuild that failed fails the turn with the rebuild's own reason, never with a
 * reason nobody gave.
 */
final class TurnsAndRebuildsTest extends KernelTestCase
{
	use FreshDatabase;
	use Providers;
	use Steps;

	private StandInContainers $containers;

	private StandInRunner $runner;

	private RecordedWork $work;

	private Turn $turn;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$this->containers = new StandInContainers();
		$this->runner = new StandInRunner();
		$container->set(ProjectContainers::class, $this->containers);
		$container->set(TurnRunner::class, $this->runner);
		$this->work = new RecordedWork();
		$container->set(WorkQueue::class, $this->work);
		self::provider();
		$commands = $container->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		$this->containers->services = [new \App\Environments\Domain\Environment\Service('nginx', 443, found: true)];
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		$this->work->queued = [];

		$project = ProjectId::fromString($container->get(QueryBus::class)->ask(new FindProjectByKeyQuery('litmind'), ProjectView::class)->id);
		$this->turn = Turn::queue(TurnId::generate(), $project, 'litmind', 'job-1', 'claude', 'Why?', null, new \DateTimeImmutable());
		$container->get(TurnRepository::class)->add($this->turn);
	}

	public function testAChangeOfServicesWaitingForARebuildDoesNotStopATurn(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new ChooseServicesCommand('litmind', ['nginx:443' => ['exposed' => true, 'names' => [], 'secure' => true]], null, [], false));

		$this->step();

		self::assertSame(TurnStatus::Running, $this->turn->status(), 'Only an image without the right program keeps a turn from starting');
	}

	public function testAnImageOutOfDateIsRebuiltOnTheTurnsAskingAndTheTurnThenStarts(): void
	{
		$this->programUpdated();

		$step = $this->step();
		self::assertFalse($step->ended);
		self::assertSame(TurnStatus::Queued, $this->turn->status(), 'It waits for the rebuild');
		self::assertSame([], $this->runner->started, 'Nothing runs on an image out of date');
		$rebuild = $this->work->queued[0]['work'] ?? null;
		self::assertInstanceOf(EnvironmentStepWork::class, $rebuild, 'The turn asked for the rebuild itself');
		self::assertSame('create', $rebuild->step);

		$this->step();
		self::assertCount(1, $this->work->queued, 'While the rebuild is under way it is not asked for again');

		self::getContainer()->get(StepRunner::class)->run($rebuild->project, $rebuild->step, $rebuild->id);
		$this->step();
		self::assertSame(TurnStatus::Running, $this->turn->status());
	}

	public function testARebuildThatFailedFailsTheTurnWithItsReason(): void
	{
		$this->programUpdated();
		$this->step();
		$rebuild = $this->work->queued[0]['work'];
		self::assertInstanceOf(EnvironmentStepWork::class, $rebuild);
		$this->containers->failure = 'The image could not be built: no space left on device';
		self::getContainer()->get(StepRunner::class)->run($rebuild->project, $rebuild->step, $rebuild->id);

		$step = $this->step();

		self::assertTrue($step->ended);
		self::assertSame(TurnStatus::Failed, $this->turn->status());
		self::assertStringContainsString('could not be rebuilt: The image could not be built: no space left', (string) $this->turn->failure());
		self::assertCount(1, $this->work->queued, 'A rebuild that failed is not tried again by itself');
	}

	private function programUpdated(): void
	{
		$environments = self::getContainer()->get(EnvironmentRepository::class);
		$environment = $environments->all()[0];
		$environment->programUpdated();
		$environments->save($environment);
	}

	private function step(): \App\Runs\Application\Command\TurnStep
	{
		$prepare = static fn (EnvironmentTarget $target): array => ['files' => new TurnFiles([]), 'turn' => new PreparedTurn(['claude', '-p'], [], 'CLAUDE_CODE_OAUTH_TOKEN', 'token')];

		return self::getContainer()->get(TurnStepper::class)->step($this->turn, 'turn-1', $prepare, 1800, 0, false);
	}
}
