<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Work;

/**
 * Runs, Application: take the next step of a turn that answers the person (TurnStepper), in the
 * worker; it queues itself again until the turn has ended. `failures` counts the reads in a row
 * that did not reach the container.
 */
final readonly class RunTurnWork implements Work
{
	public function __construct(
		public string $turnId,
		public ?string $jobTitle,
		public int $failures = 0,
	) {
	}
}
