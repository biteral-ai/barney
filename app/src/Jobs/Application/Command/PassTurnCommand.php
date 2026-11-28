<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: the job now waits for someone else: Barney when the owner has written, the
 * owner when Barney has answered. Only within the job's own project.
 */
final readonly class PassTurnCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $jobId,
		public string $turn,
	) {
	}
}
