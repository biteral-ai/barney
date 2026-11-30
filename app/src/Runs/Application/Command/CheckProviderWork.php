<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Work;

/**
 * Runs, Application: take the next step of a provider's check (TurnStepper), on the work worker,
 * which also rebuilds environments; it queues itself again until the check has ended. `failures`
 * counts the reads in a row that did not reach the container.
 */
final readonly class CheckProviderWork implements Work
{
	public function __construct(
		public string $turnId,
		public int $failures = 0,
	) {
	}
}
