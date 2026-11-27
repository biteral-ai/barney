<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application: the SSH key a machine answered with, and its fingerprint to show the owner.
 */
final readonly class ScannedHostKey
{
	public function __construct(
		public string $key,
		public string $fingerprint,
	) {
	}
}
