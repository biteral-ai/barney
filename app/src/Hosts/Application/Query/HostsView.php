<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

/**
 * Hosts, Application read model: every work host.
 */
final readonly class HostsView
{
	/**
	 * @param list<HostView> $hosts
	 */
	public function __construct(public array $hosts)
	{
	}
}
