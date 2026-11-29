<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnPurpose;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Runs, Application: handles StartTurnCommand. The turn is recorded, then queued for the worker
 * (RunTurnWork); the job's title travels with it for the agent's briefing.
 */
#[AsCommandHandler]
final readonly class StartTurnHandler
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
	 * @throws \InvalidArgumentException when the effort is not one the provider's program accepts
	 */
	public function __invoke(StartTurnCommand $command): TurnId
	{
		$target = $this->preparation->target($command->projectKey);
		$effort = $this->preparation->effort($target, $command->effort);
		$session = null;
		foreach (array_reverse($this->turns->ofJob($command->jobId)) as $earlier) {
			if (TurnPurpose::Answer === $earlier->purpose() && TurnStatus::Finished === $earlier->status() && null !== $earlier->nextSessionId()) {
				$session = $earlier->nextSessionId();
				break;
			}
		}
		$turn = Turn::queue(TurnId::generate(), ProjectId::fromString($command->projectId), $command->projectKey, $command->jobId, (string) $target->provider, $command->message, $session, $this->clock->now(), $effort);
		$this->turns->add($turn);
		$this->work->queue(new RunTurnWork($turn->id()->toString(), $command->jobTitle));

		return $turn->id();
	}
}
