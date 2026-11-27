<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Hosts, Application: trust the SSH key a host answered with, after the owner compared its
 * fingerprint with the one the machine itself shows.
 */
final readonly class TrustHostKeyCommand implements Command
{
	public function __construct(
		public string $host,
		public string $key,
		public string $fingerprint,
	) {
	}
}
