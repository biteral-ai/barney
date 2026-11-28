<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Job\Job;
use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Jobs, Application: handles StartJobCommand.
 */
#[AsCommandHandler]
final readonly class StartJobHandler
{
	public function __construct(
		private JobRepository $jobs,
		private Clock $clock,
	) {
	}

	public function __invoke(StartJobCommand $command): string
	{
		$job = Job::start(JobId::generate(), ProjectId::fromString($command->projectId), $this->clock->now());
		$this->jobs->save($job);

		return $job->id()->toString();
	}
}
