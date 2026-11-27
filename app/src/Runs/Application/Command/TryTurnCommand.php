<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Runs, Application: ask a project's agent one question, reading and searching only, outside any
 * item. Answers the TurnOutcome. It is how the owner checks that a project's environment,
 * provider and instructions work together; item conversations build on the same steps.
 */
final readonly class TryTurnCommand implements Command
{
	public function __construct(
		public string $project,
		public string $message,
	) {
	}
}
