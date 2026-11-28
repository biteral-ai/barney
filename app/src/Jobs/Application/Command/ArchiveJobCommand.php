<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: archives a job, or brings it back from the archive (`archived` false).
 */
final readonly class ArchiveJobCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $jobId,
		public bool $archived,
	) {
	}
}
