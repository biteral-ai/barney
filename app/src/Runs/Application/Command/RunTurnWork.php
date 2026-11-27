<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Work;

/**
 * Runs, Application: run one queued turn and follow it to its end, in the worker.
 */
final readonly class RunTurnWork implements Work
{
	public function __construct(
		public string $turnId,
		public string $itemTitle,
	) {
	}
}
