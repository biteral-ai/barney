<?php

declare(strict_types=1);

namespace App\Jobs\Application\Event;

use App\Jobs\Domain\Folder\FolderRepository;
use App\Jobs\Domain\Job\JobRepository;
use App\Projects\Application\Event\ProjectRemoved;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: a project being removed takes its jobs and folders with it.
 */
#[AsEventHandler]
final readonly class ProjectRemovedHandler
{
	public function __construct(
		private JobRepository $jobs,
		private FolderRepository $folders,
	) {
	}

	public function __invoke(ProjectRemoved $event): void
	{
		$project = ProjectId::fromString($event->projectId);
		foreach ($this->jobs->in($project) as $job) {
			$this->jobs->remove($job);
		}
		foreach ($this->folders->in($project) as $folder) {
			$this->folders->remove($folder);
		}
	}
}
