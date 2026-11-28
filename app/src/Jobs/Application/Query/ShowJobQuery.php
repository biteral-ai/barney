<?php

declare(strict_types=1);

namespace App\Jobs\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Jobs, Application: one job of one project. Answers with a JobView, or throws NotFound
 * when the job does not exist or belongs to another project.
 */
final readonly class ShowJobQuery implements Query
{
	public function __construct(
		public string $projectId,
		public string $jobId,
	) {
	}
}
