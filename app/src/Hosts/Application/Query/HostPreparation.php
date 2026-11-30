<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Hosts\Application\Port\ScannedHostKey;

/**
 * Hosts, Application: how far a host's preparation is, as seen from Barney. `unreachable`: SSH does
 * not answer (the script installs its server); `waiting`: SSH answers but Docker does not answer
 * Barney's key with Sysbox yet; `ready`: it does, the script has finished. `scanned` is the key the
 * machine answered with, when it did.
 */
final readonly class HostPreparation
{
	public function __construct(
		public string $state,
		public ?ScannedHostKey $scanned = null,
	) {
	}

	public function ready(): bool
	{
		return 'ready' === $this->state;
	}
}
