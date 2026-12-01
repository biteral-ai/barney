<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Environments\Application\Port\HostProxy;
use App\Environments\Application\Port\ProxyRoute;

/**
 * A work host's proxy that keeps, per host, the routes it was last given, for tests to read
 * (config/services.yaml, when@test).
 */
final class StandInProxy implements HostProxy
{
	/** @var array<string, list<ProxyRoute>> */
	public array $routes = [];

	public function route(string $hostId, array $routes): void
	{
		$this->routes[$hostId] = $routes;
	}
}
