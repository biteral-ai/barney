<?php

declare(strict_types=1);

namespace App\Jobs\Application\Query;

/**
 * Jobs, Application read model: one project's jobs, as the left column lists them: its folders
 * with their jobs, the jobs in no folder, and the archived jobs (wherever they were filed). Every
 * list is ordered by the latest activity, newest first; folders by name.
 */
final readonly class JobListView
{
	/**
	 * @param list<FolderView> $folders
	 * @param list<JobView>    $loose    not archived and in no folder
	 * @param list<JobView>    $archived
	 */
	public function __construct(
		public array $folders,
		public array $loose,
		public array $archived,
	) {
	}

	public function waitingForOwner(): int
	{
		$count = 0;
		foreach ([...$this->loose, ...array_merge(...array_map(static fn (FolderView $folder): array => $folder->jobs, $this->folders))] as $job) {
			if ('owner' === $job->turn) {
				++$count;
			}
		}

		return $count;
	}
}
