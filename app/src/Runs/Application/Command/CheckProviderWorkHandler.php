<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Application\Bus\WorkQueue;

/**
 * Runs, Application: does CheckProviderWork: one step (TurnStepper) of a turn that runs the
 * provider's program once, with its own model and no tools, on CheckProviderHandler::QUESTION,
 * then the work queues itself again after the step's delay. While the environment is still being
 * rebuilt (its new image holds the provider's program) the check waits, so it never runs on the
 * old container; a rebuild that failed fails it with the rebuild's failure. Three minutes at most
 * once started. The reply and tokens, or the failure, stay on the turn: a key the provider refuses
 * shows there.
 */
#[AsWorkHandler]
final readonly class CheckProviderWorkHandler
{
	public const int MAX_SECONDS = 180;

	public function __construct(
		private TurnRepository $turns,
		private TurnPreparation $preparation,
		private TurnStepper $stepper,
		private WorkQueue $work,
	) {
	}

	public function __invoke(CheckProviderWork $work): void
	{
		$turn = $this->turns->find(TurnId::fromString($work->turnId));
		if (null === $turn || !$turn->status()->isOpen()) {
			return;
		}
		$prepare = fn (EnvironmentTarget $target): array => $this->preparation->prepareCheck($target, $turn->message());
		$step = $this->stepper->step($turn, 'check-'.$turn->id()->toString(), $prepare, self::MAX_SECONDS, $work->failures, false);
		if (!$step->ended) {
			$this->work->queue(new CheckProviderWork($work->turnId, $step->failures), $step->delay);
		}
	}
}
