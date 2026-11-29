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
 * Runs, Application: handles CheckProviderCommand: records the check as a turn (its tokens are in
 * the ledger like any other) and queues it on the work worker, which also rebuilds environments.
 */
#[AsCommandHandler]
final readonly class CheckProviderHandler
{
	/** What a check asks: short, so it costs a few tokens, and easy to tell from an error. */
	public const string QUESTION = 'Answer with the single word: Ready.';

	public function __construct(
		private TurnRepository $turns,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	public function __invoke(CheckProviderCommand $command): TurnId
	{
		$turn = Turn::queueCheck(TurnId::generate(), ProjectId::fromString($command->projectId), $command->projectKey, $command->provider, self::QUESTION, $this->clock->now());
		$this->turns->add($turn);
		$this->work->queue(new CheckProviderWork($turn->id()->toString()));

		return $turn->id();
	}
}
