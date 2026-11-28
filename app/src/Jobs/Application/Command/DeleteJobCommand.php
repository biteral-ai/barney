<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: deletes a job for good. Only Conversations' DiscardJobCommand sends it, after removing what the other contexts hold about the job.
 */
final readonly class DeleteJobCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $jobId,
	) {
	}
}
