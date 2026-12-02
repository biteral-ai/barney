<?php

declare(strict_types=1);

namespace App\Tests\Environments\Infrastructure;

use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\ProxyRoute;
use App\Environments\Infrastructure\Docker\DockerHostProxy;
use App\Hosts\Application\Port\DockerResult;
use App\Tests\Support\RecordedHosts;
use PHPUnit\Framework\TestCase;

/**
 * Protects a work host's other containers from the proxy's upkeep: a container that has the
 * proxy's name without being the proxy (no `barney.proxy` label: something else made it) is never
 * removed, joined to a project's network or given a configuration.
 */
final class HostProxyTouchesOnlyItsOwnContainerTest extends TestCase
{
	public function testAContainerWithTheProxysNameThatIsNotTheProxyIsLeftAlone(): void
	{
		$host = $this->host(label: '');
		$proxy = new DockerHostProxy($host);

		foreach ([[], [new ProxyRoute(false, 'docs.example.devel', 'litmind', 'barney-litmind', 8080)]] as $routes) {
			try {
				$proxy->route('host-1', $routes);
				self::fail('It must refuse to act on a container that is not its own');
			} catch (ContainerFailure) {
			}
		}

		foreach ($host->calls as $call) {
			self::assertSame('container', $call[0], 'Nothing but looking at it: '.implode(' ', $call));
		}
	}

	public function testItsOwnContainerIsKeptUpAsBefore(): void
	{
		$host = $this->host(label: '1');

		new DockerHostProxy($host)->route('host-1', []);

		self::assertContains(['rm', '--force', DockerHostProxy::CONTAINER], $host->calls, 'With no route left, its own container is removed');
	}

	private function host(string $label): RecordedHosts
	{
		return new RecordedHosts(static fn (array $arguments): DockerResult => 'container' === $arguments[0] && str_contains($arguments[3] ?? '', 'Labels')
			? new DockerResult(0, $label."\n", '')
			: new DockerResult(0, '{"barney-other-net":{}}', ''));
	}
}
