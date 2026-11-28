<?php

declare(strict_types=1);

namespace App\Jobs\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Jobs, Application: a project's jobs, as the left column lists them. Answers with a JobListView.
 */
final readonly class JobListQuery implements Query
{
	public function __construct(public string $projectId)
	{
	}
}
