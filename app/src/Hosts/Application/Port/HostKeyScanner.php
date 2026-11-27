<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application port: asks a machine for its own SSH key (ed25519).
 */
interface HostKeyScanner
{
	/**
	 * @throws \RuntimeException when the machine does not answer
	 */
	public function scan(string $address, int $port): ScannedHostKey;
}
