<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application port: what Barney keeps on its own disk to reach a work host (its private
 * key opened, the host's pinned key, the SSH client's settings for it).
 */
interface HostFiles
{
	/**
	 * Deletes what is kept for the host of this key: once it is removed, its private key must not
	 * stay readable on the disk.
	 */
	public function forget(string $hostKey): void;
}
