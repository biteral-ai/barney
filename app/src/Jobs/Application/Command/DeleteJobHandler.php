<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: handles DeleteJobCommand.
 */
#[AsCommandHandler]
final readonly class DeleteJobHandler
{
	public function __construct(
		private JobRepository $jobs,
	) {
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(DeleteJobCommand $command): void
	{
		$job = $this->jobs->get(JobId::fromString($command->jobId), ProjectId::fromString($command->projectId));
		$this->jobs->remove($job);
	}
}
