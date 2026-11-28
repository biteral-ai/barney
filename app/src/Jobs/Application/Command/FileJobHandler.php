<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Folder\FolderId;
use App\Jobs\Domain\Folder\FolderRepository;
use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: handles FileJobCommand. The folder must be the job's project's.
 */
#[AsCommandHandler]
final readonly class FileJobHandler
{
	public function __construct(
		private JobRepository $jobs,
		private FolderRepository $folders,
	) {
	}

	/**
	 * @throws NotFound when the job or the folder is not the project's
	 */
	public function __invoke(FileJobCommand $command): void
	{
		$job = $this->jobs->get(JobId::fromString($command->jobId), ProjectId::fromString($command->projectId));
		$folderId = null;
		if (null !== $command->folderId) {
			try {
				$folderId = $this->folders->get(FolderId::fromString($command->folderId), $job->projectId())->id();
			} catch (\InvalidArgumentException) {
				throw new NotFound('No such folder.');
			}
		}
		$job->fileIn($folderId);
		$this->jobs->save($job);
	}
}
