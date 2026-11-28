<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: the person names a job. Suggested titles no longer replace it.
 */
final readonly class RenameJobCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $jobId,
		public string $title,
	) {
	}
}
