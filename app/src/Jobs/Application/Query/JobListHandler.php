<?php

declare(strict_types=1);

namespace App\Jobs\Application\Query;

use App\Jobs\Domain\Folder\FolderRepository;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: handles JobListQuery.
 */
#[AsQueryHandler]
final readonly class JobListHandler
{
	public function __construct(
		private JobRepository $jobs,
		private FolderRepository $folders,
	) {
	}

	public function __invoke(JobListQuery $query): JobListView
	{
		$projectId = ProjectId::fromString($query->projectId);
		$byFolder = [];
		$loose = [];
		$archived = [];
		foreach ($this->jobs->in($projectId) as $job) {
			$view = JobView::of($job);
			if ($job->isArchived()) {
				$archived[] = $view;
			} elseif (null !== $view->folderId) {
				$byFolder[$view->folderId][] = $view;
			} else {
				$loose[] = $view;
			}
		}
		$folders = [];
		foreach ($this->folders->in($projectId) as $folder) {
			$folders[] = new FolderView($folder->id()->toString(), $folder->name(), $byFolder[$folder->id()->toString()] ?? []);
		}

		return new JobListView($folders, $loose, $archived);
	}
}
