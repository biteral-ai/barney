<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Command\AddProjectWithEnvironmentCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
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
 * Protects a project's name: renamed from its page (the name dialog), its key kept; an empty name
 * is refused; a rename without the page's form token changes nothing; a repository named as one
 * of Barney's own containers gets another key. (That a new project is
 * called after its repository is SettingsWizardsTest's.)
 */
final class ProjectNameTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;

	private KernelBrowser $browser;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		self::getContainer()->set(ProjectContainers::class, new StandInContainers());
		self::signIn($this->browser);
		self::provider();
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$commands->dispatch(new AddProjectWithEnvironmentCommand('litmind-web', new ConfigureEnvironmentCommand('litmind-web', 'sarge', 'https://github.com/litmind/litmind-web', provider: 'claude')));
	}

	public function testAProjectIsRenamedAndKeepsItsKey(): void
	{
		$this->rename('Litmind', $this->token());

		self::assertResponseRedirects('/settings/projects/litmind-web');
		self::assertSame('Litmind', $this->project()->name);
	}

	public function testARepositoryNamedAsOneOfBarneysOwnContainersGetsAnotherKey(): void
	{
		$page = $this->browser->request('GET', '/settings/new/projects');
		$token = (string) $page->filter('.workspaceMain form input[name=_token]')->attr('value');

		$this->browser->request('POST', '/settings/new/projects', ['_token' => $token, 'repository' => 'https://github.com/litmind/app', 'host' => 'sarge', 'provider' => 'claude']);

		self::assertResponseRedirects('/settings/projects/app-2', null, 'A project keyed "app" would build its container over barney-app');
	}

	public function testAnEmptyNameIsRefused(): void
	{
		$this->rename('  ', $this->token());

		self::assertSelectorExists('.alert-danger');
		self::assertSame('litmind-web', $this->project()->name);
	}

	public function testARenameWithoutThePagesTokenChangesNothing(): void
	{
		$this->rename('Mallory', 'forged');

		self::assertSame('litmind-web', $this->project()->name);
	}

	private function rename(string $name, string $token): void
	{
		$this->browser->request('POST', '/settings/projects/litmind-web/name', ['_token' => $token, 'name' => $name]);
	}

	/**
	 * The token the rename button gives the name dialog.
	 */
	private function token(): string
	{
		return (string) $this->browser->request('GET', '/settings/projects/litmind-web')->filter('button[data-dialog-url-param$="/name"]')->attr('data-dialog-token-param');
	}

	private function project(): ProjectView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new FindProjectByKeyQuery('litmind-web'), ProjectView::class);
	}
}
