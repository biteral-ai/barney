<?php

declare(strict_types=1);

namespace App\Tests\Environments\Application;

use App\Environments\Application\Command\ChooseCommandsCommand;
use App\Environments\Application\Command\ChooseServicesCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\StepRunner;
use App\Environments\Application\Command\StepStarter;
use App\Environments\Application\Command\StopEnvironmentStepCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\Service;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\Steps;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects the critical path of an environment, with the host replaced by a stand-in: each
 * project gets its own container, volumes and deploy key; a failure on the host is kept on the
 * environment with its step, replaced by the next one and cleared by any step that goes well; a
 * successful setup makes it ready; a step the queue gives twice is not run twice, a cancelled
 * one's work does nothing, a stopped one ends as stopped; a Compose file that cannot be read
 * leaves what was known about services and files as it was.
 */
final class CreatingAnEnvironmentTest extends KernelTestCase
{
	use FreshDatabase;
	use Steps;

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
		self::runStep('litmind', 'create');
		self::runStep('wheeeels', 'create');

		[$litmind, $wheeeels] = $this->containers->created;
		self::assertSame('barney-litmind', $litmind->containerName);
		self::assertSame('barney-wheeeels', $wheeeels->containerName);
		self::assertSame([], array_intersect($litmind->volumes, $wheeeels->volumes), 'Two projects must never share a volume');
	}

	public function testAFailureOnTheHostIsKeptOnTheEnvironmentWithItsStep(): void
	{
		$this->containers->failure = 'The image could not be built: no space left on device';
		self::assertStringContainsString('no space left', (string) self::runStep('litmind', 'create'));

		$view = $this->saved();
		self::assertSame('configured', $view->stage);
		self::assertStringContainsString('no space left', (string) $view->lastFailure);
		self::assertSame('create', $view->lastFailureStep);
		self::assertNull($view->activity, 'A step that failed is over');
	}

	public function testASuccessfulSetupMakesTheEnvironmentReady(): void
	{
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		self::assertNull(self::runStep('litmind', 'setup'));

		self::assertSame(['make init'], $this->containers->ran);
		self::assertSame('ready', $this->saved()->stage);
	}

	public function testANewFailureReplacesTheOldOneAndAnyStepThatGoesWellClearsIt(): void
	{
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		$this->containers->exitCode = 2;
		$this->containers->printed = "make: *** [init] Error 2\n";
		self::assertSame('The setup command ended with code 2.', self::runStep('litmind', 'setup'));
		$view = $this->saved();
		self::assertSame('setup', $view->lastFailureStep);
		self::assertStringContainsString('Error 2', $view->problems[0]['evidence'], 'What it printed is kept as the evidence');
		self::assertSame('cloned', $view->stage);

		$this->containers->exitCode = 1;
		self::assertSame('The setup command ended with code 1.', self::runStep('litmind', 'setup'));
		self::assertSame('The setup command ended with code 1.', $this->saved()->lastFailure, 'The failure shown is the last one, not the first');

		$this->containers->exitCode = 0;
		self::assertNull(self::runStep('litmind', 'clone'));
		self::assertNotNull($this->saved()->lastFailure, 'A fetch that goes well does not hide the setup that failed');
		self::assertNull(self::runStep('litmind', 'setup'));
		self::assertNull($this->saved()->lastFailure);

		$this->commands->dispatch(new ChooseCommandsCommand('litmind', 'custom', 'make init', 'make start', null));
		$this->containers->exitCode = 1;
		self::assertNotNull(self::runStep('litmind', 'start'));
		$this->containers->exitCode = 0;
		self::assertNull(self::runStep('litmind', 'start'));
		$view = $this->saved();
		self::assertNull($view->lastFailure, 'A start that goes well clears the failure of the one before');
		self::assertSame([], $view->problems);
	}

	public function testAStepTheQueueGivesASecondTimeIsNotRunAgain(): void
	{
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		$container = self::getContainer();
		$id = $container->get(StepStarter::class)->begin('litmind', 'setup');
		// Its first worker took it, then went away before its end.
		$environment = $this->environment('litmind');
		$environment->take($id, new \DateTimeImmutable());
		$container->get(EnvironmentRepository::class)->save($environment);

		$failure = $container->get(StepRunner::class)->run('litmind', 'setup', $id);

		self::assertStringContainsString('worker', (string) $failure);
		self::assertSame([], $this->containers->ran, 'The setup must not run a second time');
		self::assertSame(['barney-litmind'], $this->containers->ended, 'What the first run left in the container is ended');
		$view = $this->saved();
		self::assertNull($view->activity);
		self::assertSame('worker-gone', $view->problems[0]['kind']);
	}

	public function testTheWorkOfACancelledStepDoesNothing(): void
	{
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		$id = self::getContainer()->get(StepStarter::class)->begin('litmind', 'setup');
		self::assertTrue($this->saved()->activityQueued, 'Asked for, waiting for a worker');

		$this->commands->dispatch(new StopEnvironmentStepCommand('litmind'));
		self::assertNull(self::getContainer()->get(StepRunner::class)->run('litmind', 'setup', $id));

		self::assertSame([], $this->containers->ran);
		$view = $this->saved();
		self::assertSame('cloned', $view->stage);
		self::assertNull($view->activity);
		self::assertNull($view->lastFailure, 'Cancelling what never started is no failure');
	}

	public function testAStepStoppedWhileItRunsEndsAsStopped(): void
	{
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		$this->containers->during = fn () => $this->commands->dispatch(new StopEnvironmentStepCommand('litmind'));

		self::assertSame('It was stopped.', self::runStep('litmind', 'setup'));

		$view = $this->saved();
		self::assertSame('cloned', $view->stage, 'A stopped setup did not make it ready');
		self::assertSame('stopped', $view->problems[0]['kind']);
		self::assertNull($view->activity);
		self::assertFalse($view->stopAsked);
	}

	public function testALookThatCannotReadTheComposeFileKeepsWhatWasKnownAndSaysSo(): void
	{
		$this->containers->services = [new Service('nginx', 443, found: true)];
		$this->containers->files = [new NeededFile('app/.env', 'compose.yaml')];
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		$this->commands->dispatch(new ChooseServicesCommand('litmind', ['nginx:443' => ['exposed' => true, 'names' => ['litmind.devel'], 'secure' => true]], null, [], false));

		$this->containers->services = [];
		$this->containers->files = [];
		$this->containers->composeUnread = 'yaml: line 3: mapping values are not allowed in this context';
		self::assertNull(self::runStep('litmind', 'clone'), 'The fetch itself went well');

		$view = $this->saved();
		self::assertSame(['litmind.devel'], $view->services[0]['names'], 'What the owner chose for a service is not erased by a file that stopped parsing');
		self::assertSame(['app/.env'], $view->missingFiles);
		self::assertSame('compose-unread', $view->foreseen[0]['kind']);
		self::assertStringContainsString('line 3', $view->foreseen[0]['evidence']);

		$this->containers->composeUnread = null;
		self::runStep('litmind', 'clone');
		$view = $this->saved();
		self::assertSame([], $view->services, 'Read again, with no service: now there is none');
		self::assertSame([], $view->foreseen);
	}

	public function testAProgramTheCommandsCallThatTheImageLacksIsToldBeforeTheSetupRuns(): void
	{
		$this->containers->lacks = ['make', 'jq'];
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');

		$view = $this->saved();
		self::assertSame(['missing-program'], array_column($view->foreseen, 'kind'), 'Only what its commands call: make, not jq');
		self::assertSame('make', $view->foreseen[0]['subject']);

		$this->containers->lacks = [];
		$this->commands->dispatch(new ChooseCommandsCommand('litmind', 'custom', 'sudo apt-get install -y libvips-dev && make init', null, null));
		self::runStep('litmind', 'clone');
		$view = $this->saved();
		self::assertSame(['needs-root'], array_column($view->foreseen, 'kind'), 'The agent is not root in its container');
		self::assertSame('libvips-dev', $view->foreseen[0]['subject'], 'What it wanted to install can go in the image instead');
	}

	public function testAStartCommandThatKeepsRunningIsAStartThatWorkedAndStoppingEndsIt(): void
	{
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		self::runStep('litmind', 'setup');
		$this->commands->dispatch(new ChooseCommandsCommand('litmind', 'custom', 'npm ci', 'npm run dev', null));
		$this->containers->keptRunning = true;

		self::assertNull(self::runStep('litmind', 'start'), 'A server in the foreground never ends: that is not a failure');
		self::assertNull($this->saved()->lastFailure);

		$this->containers->ran = [];
		self::assertNull(self::runStep('litmind', 'stop'), 'With no stop command, stopping ends what the start left running');
		self::assertSame([], $this->containers->ran, 'No command to run');
		self::assertSame(['barney-litmind'], $this->containers->endedStarts);

		$this->commands->dispatch(new ChooseCommandsCommand('litmind', 'custom', 'npm ci', null, null));
		self::assertStringContainsString('no stop command', (string) self::runStep('litmind', 'stop'), 'Nothing to stop with, nothing started');
	}

	/**
	 * The environment as saved, read afresh: nothing this test's process still holds in memory.
	 */
	private function saved(string $project = 'litmind'): EnvironmentView
	{
		self::getContainer()->get(EntityManagerInterface::class)->clear();

		return $this->queries->ask(new ShowEnvironmentQuery($project), EnvironmentView::class);
	}

	private function environment(string $project): Environment
	{
		foreach (self::getContainer()->get(EnvironmentRepository::class)->all() as $environment) {
			if ($project === $environment->projectKey()) {
				return $environment;
			}
		}
		self::fail('No environment for '.$project);
	}
}
