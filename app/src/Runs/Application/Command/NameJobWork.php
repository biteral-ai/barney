<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\QuickWork;

/**
 * Runs, Application: take the next step of naming a job (TurnStepper), on the quick worker; it
 * queues itself again until the naming has ended. `failures` counts the reads in a row that did
 * not reach the container.
 */
final readonly class NameJobWork implements QuickWork
{
	public function __construct(
		public string $turnId,
		public int $failures = 0,
	) {
	}
}
