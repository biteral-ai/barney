<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\Port\ReportedLimits;
use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: keep the limits a provider reported with a turn.
 */
final readonly class ReportLimitsCommand implements Command
{
	public function __construct(
		public string $key,
		public ReportedLimits $limits,
	) {
	}
}
