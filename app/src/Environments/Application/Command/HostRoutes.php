<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\HostProxy;
use App\Environments\Application\Port\ProxyRoute;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Environments\Domain\Environment\Stage;

/**
 * Environments, Application: brings a work host's proxy in line with the services exposed by name
 * in every built environment on that host (docs/decisions/2026-12-01-project-tabs.md). Run by the
 * worker after a container is built and before one is removed (its network must be left first).
 */
final readonly class HostRoutes
{
	public function __construct(
		private EnvironmentRepository $environments,
		private HostProxy $proxy,
	) {
	}

	/**
	 * @param string|null $leaving the project whose container is about to go, routed no more
	 *
	 * @throws ContainerFailure
	 */
	public function refresh(string $hostId, ?string $leaving = null): void
	{
		$routes = [];
		foreach ($this->environments->all() as $environment) {
			if ($hostId !== $environment->hostId() || Stage::Configured === $environment->stage() || $leaving === $environment->projectKey()) {
				continue;
			}
			foreach ($environment->services() as $service) {
				foreach ($service->exposed ? $service->names : [] as $name) {
					$routes[] = new ProxyRoute($service->secure, $name, $environment->projectKey(), $environment->containerName(), $service->port);
				}
			}
		}
		$this->proxy->route($hostId, $routes);
	}
}
