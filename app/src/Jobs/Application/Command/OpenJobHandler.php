<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Job\Job;
use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Jobs\Domain\Job\Source;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Jobs, Application: handles OpenJobCommand.
 *
 * Does not check that the project exists: the caller resolved it through the Projects context
 * (its CurrentProject port or its FindProjectByKey query) before sending the command.
 */
#[AsCommandHandler]
final readonly class OpenJobHandler
{
	public function __construct(
		private JobRepository $jobs,
		private Clock $clock,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the title, the project id or the source is not valid
	 * @throws \ValueError               when the source is unknown
	 */
	public function __invoke(OpenJobCommand $command): JobId
	{
		$job = Job::open(
			JobId::generate(),
			ProjectId::fromString($command->projectId),
			$command->title,
			Source::from($command->source),
			$this->clock->now(),
		);
		$this->jobs->save($job);

		return $job->id();
	}
}
