<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Runs, Application: deletes a job's turns for good, when the job itself is deleted. The caller
 * checked that none is still running.
 */
final readonly class ForgetJobTurnsCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $jobId,
	) {
	}
}
