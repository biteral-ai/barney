<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: how much a work host has.
 */
final readonly class HostCapacity
{
	public function __construct(
		public int $memoryBytes,
		public int $processors,
	) {
	}
}
