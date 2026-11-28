<?php

declare(strict_types=1);

namespace App\Jobs\Application\Query;

/**
 * Jobs, Application read model: a folder and its jobs that are not archived, the latest activity
 * first.
 */
final readonly class FolderView
{
	/**
	 * @param list<JobView> $jobs
	 */
	public function __construct(
		public string $id,
		public string $name,
		public array $jobs,
	) {
	}
}
