<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Runs\Application\Event\TurnEnded;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Application\Bus\EventBus;
use App\Shared\Application\Bus\WorkQueue;

/**
 * Runs, Application: does RunTurnWork in the worker: one step of the turn (TurnStepper: it starts
 * once the environment is free, then is read every second, a line per action the agent takes
 * saved so the job's page follows it), then the work queues itself again after the step's delay.
 * Once the turn has ended, finished or failed, it announces TurnEnded. A turn longer than thirty
 * minutes is stopped and fails.
 */
#[AsWorkHandler]
final readonly class RunTurnWorkHandler
{
	public const int MAX_SECONDS = 1800;

	public function __construct(
		private TurnRepository $turns,
		private TurnPreparation $preparation,
		private TurnStepper $stepper,
		private WorkQueue $work,
		private EventBus $events,
	) {
	}

	public function __invoke(RunTurnWork $work): void
	{
		$turn = $this->turns->find(TurnId::fromString($work->turnId));
		if (null === $turn || !$turn->status()->isOpen()) {
			return;
		}
		$prepare = fn (EnvironmentTarget $target): array => $this->preparation->prepare($target, $turn->projectKey(), $this->runId($turn), $turn->message(), $turn->resumedSessionId(), $this->briefing($work->jobTitle), $turn->effort(), $turn->model());
		$step = $this->stepper->step($turn, $this->runId($turn), $prepare, self::MAX_SECONDS, $work->failures, false);
		if (!$step->ended) {
			$this->work->queue(new RunTurnWork($work->turnId, $work->jobTitle, $step->failures), $step->delay);

			return;
		}
		$this->events->publish(new TurnEnded(
			$turn->id()->toString(),
			$turn->projectId()->toString(),
			$turn->job(),
			TurnStatus::Failed === $turn->status(),
			TurnStatus::Failed === $turn->status() ? (string) $turn->failure() : (string) $turn->reply(),
			$turn->totalTokens(),
		));
	}

	private function runId(Turn $turn): string
	{
		return 'turn-'.$turn->id()->toString();
	}

	/**
	 * What the agent is told about its situation, before the owner's guidance.
	 */
	private function briefing(?string $jobTitle): string
	{
		return implode("\n", [
			'# Working with Barney',
			'',
			'You are working on one job of this project, through Barney, the owner\'s interface to its agents.',
			null === $jobTitle ? 'The job has no title yet: it starts with the message below.' : 'The job: "'.$jobTitle.'".',
			'In this phase you may read and search the repository; you cannot change anything.',
			'When something needs the owner\'s decision, end your reply with that question, plainly.',
		]);
	}
}
