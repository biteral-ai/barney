<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Runs, Application: handles ExpireStaleTurns. A turn running ten minutes past the longest a turn
 * may run (RunTurnWorkHandler::MAX_SECONDS), or queued for longer than a turn may wait for its
 * environment plus that, has lost the work that followed it: it fails, saying so in its
 * conversation (TurnAnnouncer), and its job goes back to the owner.
 */
#[AsCommandHandler]
final readonly class ExpireStaleTurnsHandler
{
	public function __construct(
		private TurnRepository $turns,
		private TurnAnnouncer $announcer,
		private Clock $clock,
	) {
	}

	public function __invoke(ExpireStaleTurns $command): int
	{
		$now = $this->clock->now();
		$startedBefore = $now->modify('-'.(RunTurnWorkHandler::MAX_SECONDS + 600).' seconds');
		$queuedBefore = $now->modify('-'.(TurnStepper::MAX_WAIT + RunTurnWorkHandler::MAX_SECONDS + 600).' seconds');
		$expired = 0;
		foreach ($this->turns->stale($startedBefore, $queuedBefore) as $turn) {
			$turn->fail('Nothing followed this turn any more (Barney\'s worker stopped or was restored), so it was ended.', $turn->tokens(), $now);
			$this->turns->save($turn);
			$this->announcer->announce($turn);
			++$expired;
		}

		return $expired;
	}
}
