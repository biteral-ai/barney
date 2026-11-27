<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application: the usage limits a provider reported with a turn: how much of each
 * window is used (0 to 1) and when it starts again.
 */
final readonly class ReportedLimits
{
	public function __construct(
		public ?float $weeklyUtilization,
		public ?\DateTimeImmutable $weeklyResetsAt,
		public ?float $sessionUtilization,
		public ?\DateTimeImmutable $sessionResetsAt,
	) {
	}
}
