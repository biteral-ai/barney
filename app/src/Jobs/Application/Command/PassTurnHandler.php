<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Job\IllegalMove;
use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Jobs\Domain\Job\Turn;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Jobs, Application: handles PassTurnCommand.
 */
#[AsCommandHandler]
final readonly class PassTurnHandler
{
	public function __construct(
		private JobRepository $jobs,
		private Clock $clock,
	) {
	}

	/**
	 * @throws NotFound    when the job is not in that project
	 * @throws IllegalMove when the job is closed
	 */
	public function __invoke(PassTurnCommand $command): void
	{
		$job = $this->jobs->get(JobId::fromString($command->jobId), ProjectId::fromString($command->projectId));
		$turn = Turn::from($command->turn);
		if ($job->turn() === $turn) {
			return;
		}
		$job->handTo($turn, $this->clock->now());
		$this->jobs->save($job);
	}
}
