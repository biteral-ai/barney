<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Jobs, Application: handles ArchiveJobCommand.
 */
#[AsCommandHandler]
final readonly class ArchiveJobHandler
{
	public function __construct(
		private JobRepository $jobs,
		private Clock $clock,
	) {
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(ArchiveJobCommand $command): void
	{
		$job = $this->jobs->get(JobId::fromString($command->jobId), ProjectId::fromString($command->projectId));
		if ($command->archived) {
			$job->archive($this->clock->now());
		} else {
			$job->unarchive();
		}
		$this->jobs->save($job);
	}
}
