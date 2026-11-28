<?php

declare(strict_types=1);

namespace App\Tests\Environments\Application;

use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Command\RunProjectCommandCommand;
use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects the critical path of an environment, with the host replaced by a stand-in: each
 * project gets its own container, volumes and deploy key; a failure on the host is kept on the
 * environment; a successful setup makes it ready.
 */
final class CreatingAnEnvironmentTest extends KernelTestCase
{
	use FreshDatabase;

	private CommandBus $commands;

	private QueryBus $queries;

	private StandInContainers $containers;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$this->containers = new StandInContainers();
		$container->set(ProjectContainers::class, $this->containers);
		$this->commands = $container->get(CommandBus::class);
		$this->queries = $container->get(QueryBus::class);

		$this->commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		foreach (['litmind', 'wheeeels'] as $project) {
			$this->commands->dispatch(new AddProjectCommand($project, ucfirst($project)));
			$this->commands->dispatch(new ConfigureEnvironmentCommand($project, 'sarge', 'git@github.com:tincat/'.$project.'.git', setupCommand: 'make init'));
		}
	}

	public function testEachProjectGetsItsOwnContainerAndVolumes(): void
	{
		$this->commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$this->commands->dispatch(new CreateEnvironmentCommand('wheeeels'));

		[$litmind, $wheeeels] = $this->containers->created;
		self::assertSame('barney-litmind', $litmind->containerName);
		self::assertSame('barney-wheeeels', $wheeeels->containerName);
		self::assertSame([], array_intersect($litmind->volumes, $wheeeels->volumes), 'Two projects must never share a volume');
	}

	public function testAFailureOnTheHostIsKeptOnTheEnvironment(): void
	{
		$this->containers->failure = 'The image could not be built: no space left on device';
		try {
			$this->commands->dispatch(new CreateEnvironmentCommand('litmind'));
			self::fail('The failure must reach the caller');
		} catch (ContainerFailure) {
		}

		$view = $this->queries->ask(new ShowEnvironmentQuery('litmind'), EnvironmentView::class);
		self::assertSame('configured', $view->stage);
		self::assertStringContainsString('no space left', (string) $view->lastFailure);
	}

	public function testASuccessfulSetupMakesTheEnvironmentReady(): void
	{
		$this->commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$this->commands->dispatch(new \App\Environments\Application\Command\CloneRepositoryCommand('litmind'));
		$this->commands->dispatch(new RunProjectCommandCommand('litmind', RunProjectCommandCommand::SETUP));

		self::assertSame(['make init'], $this->containers->ran);
		self::assertSame('ready', $this->queries->ask(new ShowEnvironmentQuery('litmind'), EnvironmentView::class)->stage);
	}
}

/**
 * A work host that records what it was asked and does nothing.
 */
final class StandInContainers implements ProjectContainers
{
	/** @var list<EnvironmentSpec> */
	public array $created = [];

	/** @var list<string> */
	public array $ran = [];

	public ?string $failure = null;

	public function create(EnvironmentSpec $spec): void
	{
		if (null !== $this->failure) {
			throw new ContainerFailure($this->failure);
		}
		$this->created[] = $spec;
	}

	public function deployKey(EnvironmentSpec $spec): string
	{
		return 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIEYsaxEEO2i4 barney-'.$spec->projectKey;
	}

	public function cloneOrFetch(EnvironmentSpec $spec): string
	{
		return 'Cloning into '.$spec->workingDirectory;
	}

	public function suggestCommands(EnvironmentSpec $spec): array
	{
		return ['setup' => 'make init', 'start' => 'make start'];
	}

	public function run(EnvironmentSpec $spec, string $command, int $timeoutSeconds, ?callable $onOutput = null): CommandRun
	{
		$this->ran[] = $command;

		return new CommandRun(0, 'done');
	}

	public function isRunning(EnvironmentSpec $spec): ?bool
	{
		return [] === $this->created ? null : true;
	}
}
