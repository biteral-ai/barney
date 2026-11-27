<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Hosts, Application: handles ListHostsQuery.
 */
#[AsQueryHandler]
final readonly class ListHostsHandler
{
	public function __construct(private HostRepository $hosts)
	{
	}

	public function __invoke(ListHostsQuery $query): HostsView
	{
		return new HostsView(array_map(HostViews::of(...), $this->hosts->all()));
	}
}
