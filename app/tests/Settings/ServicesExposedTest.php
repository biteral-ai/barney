<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Command\ChooseServicesCommand;
use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Port\ProxyRoute;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Environments\Domain\Environment\Service;
use App\Hosts\Application\Command\AddHostCommand;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostView;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Command\RemoveProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\StandInProxy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects a project's exposed services (docs/decisions/2026-12-01-project-tabs.md), with the work
 * host and its proxy replaced by stand-ins (the work runs at once in tests): the Compose file's
 * services are listed, not exposed; one exposed without names gets the first free port of the
 * work host, and another project on that host the next, each published when its container is
 * built; one with names goes through the host's proxy, refused when another project answers to
 * the name; one that listens only inside its container cannot be exposed; a removed project's
 * names leave the proxy before its container goes.
 */
final class ServicesExposedTest extends WebTestCase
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
		$this->containers->services = [new Service('nginx', 443, secure: true, found: true), new Service('mailpit', 8025, secure: false, found: true), new Service('redis', 6379, found: true, local: true)];
		self::getContainer()->set(ProjectContainers::class, $this->containers);
		self::signIn($this->browser);
		self::provider();
		self::getContainer()->get(CommandBus::class)->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$this->project('litmind');
	}

	public function testTheComposeFilesServicesAreListedNotExposed(): void
	{
		$this->browser->request('GET', '/settings/projects/litmind?tab=services');
		self::assertSelectorTextContains('.workspaceMain table', 'mailpit');
		self::assertSame([false, false, false], array_map(static fn (array $service): bool => $service['exposed'], $this->environment('litmind')->services));
	}

	public function testAServiceWithoutNamesGetsTheFirstFreePortOfItsHost(): void
	{
		$this->post('litmind', ['services' => [['key' => 'mailpit:8025', 'exposed' => '1']], 'do' => 'save']);
		self::assertResponseRedirects('/settings/projects/litmind?tab=services');
		self::assertSame(Service::FIRST_PORT, $this->service('litmind', 'mailpit:8025')['hostPort']);
		$built = $this->containers->created;
		self::assertCount(2, $built, 'Rebuilt');
		self::assertSame([['host' => Service::FIRST_PORT, 'container' => 8025]], $built[1]->published, 'Publishing it');

		$this->project('starring');
		$this->post('starring', ['services' => [['key' => 'mailpit:8025', 'exposed' => '1']], 'do' => 'save']);
		self::assertSame(Service::FIRST_PORT + 1, $this->service('starring', 'mailpit:8025')['hostPort'], 'Another project on the host gets the next');
	}

	public function testANameGoesThroughTheProxyAndIsRefusedWhenAnotherProjectAnswersToIt(): void
	{
		$this->post('litmind', ['services' => [['key' => 'nginx:443', 'exposed' => '1', 'names' => 'litmind.es.devel litmind.com.devel', 'secure' => '1']], 'do' => 'save']);
		$routes = self::getContainer()->get(StandInProxy::class)->routes[$this->hostId()] ?? [];
		self::assertSame(['litmind.es.devel', 'litmind.com.devel'], array_map(static fn (ProxyRoute $route): string => $route->name, $routes));
		self::assertSame([true, 'barney-litmind', 443], [$routes[0]->secure, $routes[0]->containerName, $routes[0]->port]);
		self::assertNull($this->service('litmind', 'nginx:443')['hostPort'], 'Reached by name, it takes no port of the host');

		$this->project('starring');
		$this->post('starring', ['services' => [['key' => 'nginx:443', 'exposed' => '1', 'names' => 'litmind.es.devel', 'secure' => '1']], 'do' => 'save']);
		self::assertSelectorTextContains('.alert-danger', 'litmind.es.devel');
		self::assertFalse($this->service('starring', 'nginx:443')['exposed']);
	}

	public function testAServiceListeningOnlyInsideItsContainerCannotBeExposed(): void
	{
		$this->post('litmind', ['services' => [['key' => 'redis:6379', 'exposed' => '1']], 'do' => 'save']);
		self::assertSelectorExists('.alert-danger');
		self::assertFalse($this->service('litmind', 'redis:6379')['exposed']);
	}

	public function testAServiceIsAddedAndTakenAwayByTheOwner(): void
	{
		$this->post('litmind', ['new' => ['name' => 'docs', 'port' => '8080', 'names' => ''], 'do' => 'add']);
		self::assertTrue($this->service('litmind', 'docs:8080')['exposed']);
		self::assertCount(1, $this->containers->created, 'Added, not rebuilt yet');

		$this->post('litmind', ['do' => 'remove:docs:8080']);
		self::assertNotContains('docs:8080', array_map(static fn (array $service): string => $service['name'].':'.$service['port'], $this->environment('litmind')->services));
		$this->post('litmind', ['do' => 'remove:mailpit:8025']);
		self::assertCount(3, $this->environment('litmind')->services, 'One found in the Compose file stays');
	}

	public function testARemovedProjectsNamesLeaveTheProxy(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new ChooseServicesCommand('litmind', ['nginx:443' => ['exposed' => true, 'names' => ['litmind.es.devel'], 'secure' => true]], rebuild: true));
		self::assertCount(1, self::getContainer()->get(StandInProxy::class)->routes[$this->hostId()]);

		self::getContainer()->get(CommandBus::class)->dispatch(new RemoveProjectCommand('litmind'));
		self::assertSame([], self::getContainer()->get(StandInProxy::class)->routes[$this->hostId()]);
		self::assertSame(['barney-litmind'], $this->containers->removed);
	}

	private function project(string $key): void
	{
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddProjectCommand($key, ucfirst($key)));
		$commands->dispatch(new ConfigureEnvironmentCommand($key, 'sarge', 'git@github.com:litmind/'.$key.'.git', provider: 'claude'));
		$commands->dispatch(new CreateEnvironmentCommand($key));
		$commands->dispatch(new CloneRepositoryCommand($key));
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	private function post(string $key, array $fields): void
	{
		$token = $this->browser->request('GET', '/settings/projects/'.$key.'?tab=services')->filter('.workspaceMain form input[name=_token]')->attr('value');
		$this->browser->request('POST', '/settings/projects/'.$key, ['_token' => $token, 'action' => 'services', ...$fields]);
	}

	/**
	 * @return array{name: string, port: int, names: list<string>, secure: bool, exposed: bool, found: bool, local: bool, hostPort: ?int}
	 */
	private function service(string $key, string $service): array
	{
		foreach ($this->environment($key)->services as $each) {
			if ($each['name'].':'.$each['port'] === $service) {
				return $each;
			}
		}
		self::fail('No service '.$service);
	}

	private function environment(string $key): EnvironmentView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ShowEnvironmentQuery($key, false), EnvironmentView::class);
	}

	private function hostId(): string
	{
		return self::getContainer()->get(QueryBus::class)->ask(new FindHostQuery('sarge'), HostView::class)->id;
	}
}
