<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\StepStarter;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\Steps;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects how a project is set up from its page (docs/decisions/2026-12-01-guided-setup.md,
 * 2026-12-01-saying-why.md), with the work host replaced by a stand-in (the work runs at once in
 * tests): the ways the clone offers are shown and the first fills the commands; the commands come
 * from one of them, as the owner edited them, and the setup runs with them; when nothing was found
 * the page says what was looked for, and with nothing to set up (an empty repository) the
 * environment is ready; a way the clone does not offer is refused; once ready, the stop command
 * runs; a program the commands call that the image lacks is told before the setup, which waits
 * for it, and added with a rebuild that keeps the clone; a step that stopped says why, with the
 * lines that show it and what cures it; a step under way can be stopped, and nothing can be typed
 * into the part of the page that refreshes while it runs.
 */
final class DevEnvironmentTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;
	use Steps;

	private KernelBrowser $browser;

	private StandInContainers $containers;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->containers = new StandInContainers();
		$this->containers->setups = [
			new ProjectSetup('make', 'makefile', 'make init', 'make start', 'make stop'),
			new ProjectSetup('compose', 'docker/docker-compose.yml', 'docker compose --file docker/docker-compose.yml up -d --build', 'docker compose --file docker/docker-compose.yml up -d', 'docker compose --file docker/docker-compose.yml stop'),
		];
		self::getContainer()->set(ProjectContainers::class, $this->containers);
		self::signIn($this->browser);
		self::provider();
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		self::runStep('litmind', 'create');
	}

	public function testTheWaysTheCloneOffersAreShownAndTheFirstFillsTheCommands(): void
	{
		self::runStep('litmind', 'clone');

		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('.form-selectgroup', 'makefile');
		self::assertSelectorTextContains('.form-selectgroup', 'docker/docker-compose.yml');
		self::assertSame('make', $this->environment()->commandsFrom);
		self::assertSame('make stop', $this->environment()->stopCommand);
	}

	public function testTheSetupRunsWithTheCommandsAsTheOwnerLeftThem(): void
	{
		self::runStep('litmind', 'clone');

		$this->post('commands', ['from' => 'compose', 'setup' => 'docker compose --file docker/docker-compose.yml up -d --build && make keys', 'start' => 'docker compose --file docker/docker-compose.yml up -d', 'stop' => '']);
		self::assertResponseRedirects('/settings/projects/litmind');

		$environment = $this->environment();
		self::assertSame('compose', $environment->commandsFrom);
		self::assertNull($environment->stopCommand, 'An emptied command is no command');
		self::assertSame([], $this->containers->ran, 'Saving the commands runs nothing');

		$this->post('steps/setup');
		self::assertSame(['docker compose --file docker/docker-compose.yml up -d --build && make keys'], $this->containers->ran, 'The setup ran with the owner\'s edit');
		self::assertSame('ready', $this->environment()->stage);
	}

	public function testAWayTheCloneDoesNotOfferIsRefused(): void
	{
		self::runStep('litmind', 'clone');

		$this->post('commands', ['from' => 'task', 'setup' => 'task setup']);
		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.alert-danger');
		self::assertSame('make', $this->environment()->commandsFrom);
	}

	public function testWithNothingToSetUpTheEnvironmentIsReady(): void
	{
		$this->containers->setups = [];
		self::runStep('litmind', 'clone');
		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('#setup-commands', 'No Makefile, Taskfile, justfile, setup script, dev container, Compose file or language manifest was found', 'What was looked for is said, when nothing was found');

		$this->post('steps/setup');

		self::assertSame([], $this->containers->ran, 'Nothing ran');
		self::assertSame('ready', $this->environment()->stage, 'An empty repository can be worked on');
	}

	public function testOnceReadyTheStopCommandRuns(): void
	{
		self::runStep('litmind', 'clone');
		$this->post('steps/setup');

		$this->post('steps/stop');
		self::assertSame(['make init', 'make stop'], $this->containers->ran);
	}

	public function testAProgramTheCommandsCallIsAddedToTheImageWithARebuildKeepingTheClone(): void
	{
		$this->containers->setups = [new ProjectSetup('node', 'package.json', 'npm ci', null, null)];
		$this->containers->lacks = ['npm'];
		self::runStep('litmind', 'clone');
		$foreseen = $this->environment()->foreseen;
		self::assertSame(['missing-program', 'npm', ['nodejs', 'npm']], [$foreseen[0]['kind'], $foreseen[0]['subject'], $foreseen[0]['packages']]);
		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('.need.isMissing', 'Add nodejs, npm and rebuild', 'The remedy sits in its row');
		self::assertSelectorExists('.paneFoot button[disabled]', 'The setup waits for what stops it');

		$this->post('packages', ['packages' => ['nodejs', 'npm']]);
		$environment = $this->environment();
		self::assertSame(['nodejs', 'npm'], $environment->packages);
		self::assertCount(2, $this->containers->created, 'The container was built again, with the packages');
		self::assertSame('cloned', $environment->stage, 'The clone is kept');
	}

	public function testAStepThatStoppedSaysWhyWithWhatCuresIt(): void
	{
		self::runStep('litmind', 'clone');
		$this->containers->exitCode = 2;
		$this->containers->printed = "mkcert -install\nmake: mkcert: No such file or directory\nmake: *** [makefile:41: certificates] Error 127\n";
		$this->post('steps/setup');

		$page = $this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('.barneyProblemTitle', 'The setup stopped: mkcert is not installed');
		self::assertSame("mkcert -install\nmake: mkcert: No such file or directory", $page->filter('.barneyProblemEvidence')->text(null, false), 'The lines that say so, as lines');
		self::assertSelectorTextContains('.barneyProblem form button', 'Add mkcert and rebuild');
		self::assertSelectorExists('.barneySteps .step-item.isFailed', 'The step shows it did not go through');
		self::assertSelectorTextContains('.barneyRow.isOpen', 'Its setup stopped');
		self::assertSelectorTextContains('.paneFoot', 'Run the setup again');
	}

	public function testAStepThatRunsCanBeStoppedFromItsPage(): void
	{
		self::runStep('litmind', 'clone');
		$starter = self::getContainer()->get(StepStarter::class);
		$starter->begin('litmind', 'setup');

		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('.paneFoot form[action$="/halt"] button', 'Stop');
		self::assertSelectorNotExists('.workspaceMain textarea', 'Nothing to type in while a step runs: the part that refreshes holds no form');
		$this->post('halt');

		self::assertNull($this->environment()->activity, 'A step still waiting for a worker is cancelled at once');
		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('.paneFoot', 'Run the setup');
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	private function post(string $action, array $fields = []): void
	{
		$token = $this->browser->request('GET', '/settings/projects/litmind')->filter('.workspaceMain form input[name=_token]')->attr('value');
		$this->browser->request('POST', '/settings/projects/litmind/'.$action, ['_token' => $token, ...$fields]);
	}

	private function environment(): EnvironmentView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ShowEnvironmentQuery('litmind'), EnvironmentView::class);
	}
}
