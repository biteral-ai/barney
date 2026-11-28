<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: handles RenameJobCommand.
 */
#[AsCommandHandler]
final readonly class RenameJobHandler
{
	public function __construct(
		private JobRepository $jobs,
	) {
	}

	/**
	 * @throws NotFound
	 * @throws \InvalidArgumentException when the title is empty or too long
	 */
	public function __invoke(RenameJobCommand $command): void
	{
		$job = $this->jobs->get(JobId::fromString($command->jobId), ProjectId::fromString($command->projectId));
		$job->rename($command->title);
		$this->jobs->save($job);
	}
}
