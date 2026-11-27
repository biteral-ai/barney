<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Hosts\Domain\Host\HostId;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Exception\NotFound;

/**
 * Hosts, Application: handles FindHostQuery.
 */
#[AsQueryHandler]
final readonly class FindHostHandler
{
	public function __construct(private HostRepository $hosts)
	{
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(FindHostQuery $query): HostView
	{
		try {
			$host = $this->hosts->findByKey(HostKey::fromString($query->keyOrId));
		} catch (\InvalidArgumentException) {
			try {
				$host = $this->hosts->find(HostId::fromString($query->keyOrId));
			} catch (\InvalidArgumentException) {
				$host = null;
			}
		}

		return null === $host ? throw new NotFound('There is no host "'.$query->keyOrId.'".') : HostViews::of($host);
	}
}
