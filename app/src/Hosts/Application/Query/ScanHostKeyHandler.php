<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Hosts\Application\Command\HostNotReady;
use App\Hosts\Application\Port\HostKeyScanner;
use App\Hosts\Application\Port\ScannedHostKey;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Hosts, Application: handles ScanHostKeyQuery.
 */
#[AsQueryHandler]
final readonly class ScanHostKeyHandler
{
	public function __construct(
		private HostRepository $hosts,
		private HostKeyScanner $scanner,
	) {
	}

	/**
	 * @throws HostNotReady
	 */
	public function __invoke(ScanHostKeyQuery $query): ScannedHostKey
	{
		$host = $this->hosts->findByKey(HostKey::fromString($query->host)) ?? throw HostNotReady::unknown($query->host);

		return $this->scanner->scan($host->address(), $host->port());
	}
}
