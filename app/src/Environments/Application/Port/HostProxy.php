<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: the one small proxy on a work host that brings a project's sites by
 * name (docs/decisions/2026-12-01-project-tabs.md): HTTPS by the name the browser sends, never
 * opened, so the project's own certificates keep working, and plain HTTP by the Host header.
 */
interface HostProxy
{
	/** Where it listens on the work host: sarge's 80 and 443 belong to the owner's own dev setup. */
	public const int HTTPS_PORT = 8443;
	public const int HTTP_PORT = 8080;

	/**
	 * Makes the host's proxy route exactly these; with none, the proxy is taken away.
	 *
	 * @param list<ProxyRoute> $routes
	 *
	 * @throws ContainerFailure
	 */
	public function route(string $hostId, array $routes): void;
}
