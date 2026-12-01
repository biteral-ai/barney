<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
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
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects a project's Dev environment tab (docs/decisions/2026-12-01-project-tabs.md), with the
 * work host replaced by a stand-in (the work runs at once in tests): the ways the clone offers
 * are shown and the first fills the commands; the commands come from one of them, as the owner
 * edited them, and the setup runs with them; with nothing to set up (an empty repository) the
 * environment is ready; a way the clone does not offer is refused; once
 * ready, the stop command runs; the packages the chosen commands need are added with a rebuild
 * that keeps the clone.
 */
final class DevEnvironmentTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;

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
		$commands->dispatch(new CreateEnvironmentCommand('litmind'));
	}

	public function testTheWaysTheCloneOffersAreShownAndTheFirstFillsTheCommands(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));

		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('.form-selectgroup', 'makefile');
		self::assertSelectorTextContains('.form-selectgroup', 'docker/docker-compose.yml');
		self::assertSame('make', $this->environment()->commandsFrom);
		self::assertSame('make stop', $this->environment()->stopCommand);
	}

	public function testTheSetupRunsWithTheCommandsAsTheOwnerLeftThem(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));

		$this->post(['action' => 'commands', 'from' => 'compose', 'setup' => 'docker compose --file docker/docker-compose.yml up -d --build && make keys', 'start' => 'docker compose --file docker/docker-compose.yml up -d', 'stop' => '']);
		self::assertResponseRedirects('/settings/projects/litmind');

		$environment = $this->environment();
		self::assertSame('compose', $environment->commandsFrom);
		self::assertNull($environment->stopCommand, 'An emptied command is no command');
		self::assertSame(['docker compose --file docker/docker-compose.yml up -d --build && make keys'], $this->containers->ran, 'The setup ran with the owner\'s edit');
		self::assertSame('ready', $environment->stage);
	}

	public function testAWayTheCloneDoesNotOfferIsRefused(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));

		$this->post(['action' => 'commands', 'from' => 'task', 'setup' => 'task setup']);
		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.alert-danger');
		self::assertSame([], $this->containers->ran, 'Nothing ran');
		self::assertSame('make', $this->environment()->commandsFrom);
	}

	public function testWithNothingToSetUpTheEnvironmentIsReady(): void
	{
		$this->containers->setups = [];
		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));

		$this->post(['action' => 'commands', 'from' => 'custom', 'setup' => '', 'start' => '', 'stop' => '']);

		self::assertSame([], $this->containers->ran, 'Nothing ran');
		self::assertSame('ready', $this->environment()->stage, 'An empty repository can be worked on');
	}

	public function testOnceReadyTheStopCommandRuns(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));
		$this->post(['action' => 'commands', 'from' => 'make', 'setup' => 'make init', 'start' => 'make start', 'stop' => 'make stop']);

		$this->post(['action' => 'stop']);
		self::assertSame(['make init', 'make stop'], $this->containers->ran);
	}

	public function testThePackagesTheCommandsNeedAreAddedWithARebuildKeepingTheClone(): void
	{
		$this->containers->setups = [new ProjectSetup('node', 'package.json', 'npm ci', null, null, ['nodejs', 'npm'])];
		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));
		self::assertSame(['nodejs', 'npm'], $this->environment()->missingPackages);

		$this->post(['action' => 'packages']);
		$environment = $this->environment();
		self::assertSame(['nodejs', 'npm'], $environment->packages);
		self::assertSame([], $environment->missingPackages);
		self::assertCount(2, $this->containers->created, 'The container was built again, with the packages');
		self::assertSame('cloned', $environment->stage, 'The clone is kept');
	}

	/**
	 * @param array<string, string> $fields
	 */
	private function post(array $fields): void
	{
		$token = $this->browser->request('GET', '/settings/projects/litmind')->filter('.workspaceMain form input[name=_token]')->attr('value');
		$this->browser->request('POST', '/settings/projects/litmind', ['_token' => $token, ...$fields]);
	}

	private function environment(): EnvironmentView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ShowEnvironmentQuery('litmind', false), EnvironmentView::class);
	}
}
