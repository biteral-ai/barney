<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: one container's figures at one moment, as Docker measured them.
 * The CPU is a percentage of one processor (a container using two whole ones reads 200).
 */
final readonly class ContainerReading
{
	public function __construct(
		public string $name,
		public float $cpuPercent,
		public int $memoryBytes,
		public int $memoryLimitBytes,
		public int $processes,
	) {
	}
}
