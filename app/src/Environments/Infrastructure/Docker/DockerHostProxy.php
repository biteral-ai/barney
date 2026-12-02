<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\HostProxy;
use App\Environments\Application\Port\ProxyRoute;
use App\Hosts\Application\Port\WorkHosts;

/**
 * Environments, Infrastructure: the work host's proxy as one nginx container, `barney-proxy`
 * (docs/decisions/2026-12-01-project-tabs.md). It listens on HTTPS_PORT, where it reads only the
 * name a TLS connection asks for and passes the connection on unopened, and on HTTP_PORT, where it
 * routes by the Host header (websockets included). It joins the network of each project it routes
 * to and reaches the project's container by name. Its configuration is written whole from the
 * routes, checked by nginx before it replaces the one in use, and reloaded without dropping
 * connections. With no route left it is removed, leaving every project's network free.
 *
 * Its values come only from checked names (Service) and project keys, so nothing else reaches the
 * configuration.
 */
final readonly class DockerHostProxy implements HostProxy
{
	public const string CONTAINER = 'barney-proxy';

	/** The label only the proxy's container carries. */
	public const string LABEL = 'barney.proxy';
	public const string IMAGE = 'nginx:1.30.8-alpine@sha256:8eb04fe3b385090e9aa02961f77398ad09b6bf33ab07f6669a5bb7acce22c0d3';

	public function __construct(private WorkHosts $hosts)
	{
	}

	public function route(string $hostId, array $routes): void
	{
		$exists = $this->hosts->docker($hostId, ['container', 'inspect', '--format', '{{json .NetworkSettings.Networks}}', self::CONTAINER], null, 30);
		// Only a container Barney made as the proxy is touched: one of that name that is something
		// else is never removed, joined to a project's network, or given a configuration.
		if ($exists->succeeded() && '1' !== trim($this->hosts->docker($hostId, ['container', 'inspect', '--format', '{{index .Config.Labels "'.self::LABEL.'"}}', self::CONTAINER], null, 30)->output)) {
			throw new ContainerFailure('A container called '.self::CONTAINER.' on the host is not Barney\'s proxy; remove or rename it.');
		}
		if ([] === $routes) {
			if ($exists->succeeded()) {
				$this->must($hostId, ['rm', '--force', self::CONTAINER], 'The proxy could not be removed');
			}

			return;
		}
		if (!$exists->succeeded()) {
			$this->must($hostId, ['run', '--detach', '--name', self::CONTAINER, '--restart', 'unless-stopped', '--label', self::LABEL.'=1',
				'--publish', self::HTTPS_PORT.':'.self::HTTPS_PORT, '--publish', self::HTTP_PORT.':'.self::HTTP_PORT, self::IMAGE], 'The proxy could not be started', 300);
		}
		$joined = array_keys((array) json_decode($exists->succeeded() ? $exists->output : '{}', true));
		$wanted = array_values(array_unique(array_map(static fn (ProxyRoute $route): string => DockerProjectContainers::network($route->projectKey), $routes)));
		foreach (array_diff($wanted, $joined) as $network) {
			$this->must($hostId, ['network', 'connect', $network, self::CONTAINER], 'The proxy could not join '.$network);
		}
		foreach ($joined as $network) {
			if (1 === preg_match('/^barney-.+-net$/D', $network) && !\in_array($network, $wanted, true)) {
				$this->must($hostId, ['network', 'disconnect', $network, self::CONTAINER], 'The proxy could not leave '.$network);
			}
		}
		$this->must($hostId, ['exec', '-i', self::CONTAINER, 'sh', '-c', 'cat > /etc/nginx/barney.conf && nginx -t -q -c /etc/nginx/barney.conf && mv /etc/nginx/barney.conf /etc/nginx/nginx.conf && nginx -s reload'], 'The proxy refused its configuration', 60, self::configuration($routes));
	}

	/**
	 * The whole nginx configuration for these routes.
	 *
	 * @param list<ProxyRoute> $routes
	 */
	public static function configuration(array $routes): string
	{
		$map = static function (bool $secure) use ($routes): string {
			$lines = '';
			foreach ($routes as $route) {
				if ($secure === $route->secure) {
					$lines .= "\t\t".$route->name.' '.$route->containerName.':'.$route->port.";\n";
				}
			}

			return $lines;
		};
		$https = self::HTTPS_PORT;
		$http = self::HTTP_PORT;

		return <<<CONF
			# Written by Barney (DockerHostProxy): replaced whole at each change.
			worker_processes 1;
			events { worker_connections 1024; }
			stream {
				resolver 127.0.0.11 valid=10s;
				map \$ssl_preread_server_name \$barney_upstream {
					hostnames;
			{$map(true)}		default 127.0.0.1:9;
				}
				server {
					listen {$https};
					ssl_preread on;
					proxy_pass \$barney_upstream;
				}
			}
			http {
				resolver 127.0.0.11 valid=10s;
				map \$host \$barney_upstream {
					hostnames;
			{$map(false)}		default "";
				}
				map \$http_upgrade \$barney_connection {
					default upgrade;
					"" close;
				}
				server {
					listen {$http};
					client_max_body_size 0;
					location / {
						if (\$barney_upstream = "") { return 404; }
						proxy_pass http://\$barney_upstream;
						proxy_http_version 1.1;
						proxy_set_header Host \$http_host;
						proxy_set_header Upgrade \$http_upgrade;
						proxy_set_header Connection \$barney_connection;
						proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
						proxy_read_timeout 3600s;
						proxy_buffering off;
					}
				}
			}

			CONF;
	}

	/**
	 * @param list<string> $arguments
	 *
	 * @throws ContainerFailure
	 */
	private function must(string $hostId, array $arguments, string $what, int $timeout = 60, ?string $input = null): void
	{
		$result = $this->hosts->docker($hostId, $arguments, $input, $timeout);
		if (!$result->succeeded()) {
			throw new ContainerFailure($what.': '.$result->failure());
		}
	}
}
