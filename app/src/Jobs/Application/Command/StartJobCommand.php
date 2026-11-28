<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: start a job the person opens by writing to Barney; it has no title yet. Answers with its id.
 */
final readonly class StartJobCommand implements Command
{
	public function __construct(
		public string $projectId,
	) {
	}
}
