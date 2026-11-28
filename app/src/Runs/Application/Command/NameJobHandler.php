<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Runs, Application: handles NameJobCommand: records the naming as a turn of the job (so its tokens
 * count in the job's cost) and queues it on the quick worker.
 */
#[AsCommandHandler]
final readonly class NameJobHandler
{
	public function __construct(
		private TurnRepository $turns,
		private TurnPreparation $preparation,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	/**
	 * @throws NoProvider
	 */
	public function __invoke(NameJobCommand $command): TurnId
	{
		$target = $this->preparation->target($command->projectKey);
		$turn = Turn::queueTitle(TurnId::generate(), ProjectId::fromString($command->projectId), $command->projectKey, $command->jobId, (string) $target->provider, $command->firstMessage, $this->clock->now());
		$this->turns->add($turn);
		$this->work->queue(new NameJobWork($turn->id()->toString()));

		return $turn->id();
	}
}
