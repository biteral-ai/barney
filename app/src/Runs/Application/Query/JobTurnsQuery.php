<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Runs, Application: a job's turns, within its project only.
 */
final readonly class JobTurnsQuery implements Query
{
	public function __construct(
		public string $projectId,
		public string $jobId,
	) {
	}
}
