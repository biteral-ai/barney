<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\StandInContainers;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Protects every form against a request forged from another site: each route that takes a POST,
 * sent by a signed-in person without the form's token, changes nothing at all. The routes are read
 * from the router, so a route added later is covered without this test being touched. Signing in,
 * its second step, signing out and setup links have their own protection and are left out.
 */
final class EveryFormNeedsItsTokenTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;

	/** Routes whose protection is not a form token of Barney's own. */
	private const array OWN_PROTECTION = ['_preview_error', '_logout_main', 'access_sign_in', 'access_second_step', 'access_second_step_check', 'access_setup'];

	public function testNoPostChangesAnythingWithoutItsToken(): void
	{
		$browser = self::createClient();
		$browser->disableReboot();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		self::resetLimits();
		$container->set(ProjectContainers::class, new StandInContainers());
		$commands = $container->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::signIn($browser);
		$before = $this->counts();

		$posted = 0;
		foreach ($container->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
			$methods = $route->getMethods();
			if (\in_array($name, self::OWN_PROTECTION, true) || ([] !== $methods && !\in_array('POST', $methods, true))) {
				continue;
			}
			$path = (string) preg_replace_callback('/\{(\w+)\}/', static fn (array $parameter): string => match ($parameter[1]) {
				'key' => 'litmind',
				'kind' => 'claude-code',
				'name' => '2026-01-01-000000',
				default => '0190a2b4-7c3d-7e5f-8a9b-0c1d2e3f4a5b',
			}, $route->getPath());
			$browser->request('POST', $path, ['name' => 'Forged', 'key' => 'forged', 'email' => 'forged@example.test', 'body' => 'Forged', 'action' => 'install', 'project' => 'litmind']);
			$status = $browser->getResponse()->getStatusCode();
			self::assertContains($status, [400, 403, 404, 405], $name.' answered '.$status.' to a form without its token');
			++$posted;
		}

		self::assertGreaterThan(20, $posted, 'Every form route was tried');
		self::assertSame($before, $this->counts(), 'Nothing changed');
	}

	/**
	 * @return array<string, int> rows per table
	 */
	private function counts(): array
	{
		$connection = self::getContainer()->get(Connection::class);
		$counts = [];
		foreach ($connection->createSchemaManager()->listTableNames() as $table) {
			$count = $connection->fetchOne('SELECT COUNT(*) FROM '.$table);
			$counts[$table] = is_numeric($count) ? (int) $count : -1;
		}
		ksort($counts);

		return $counts;
	}
}
