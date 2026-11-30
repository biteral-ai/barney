<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Runs\Application\Port\TurnActivity;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Runs, Application: handles TurnActivityQuery.
 */
#[AsQueryHandler]
final readonly class TurnActivityHandler
{
	public function __construct(private TurnActivity $turns)
	{
	}

	public function __invoke(TurnActivityQuery $query): TurnActivityView
	{
		return new TurnActivityView(
			array_map(static fn (Turn $turn): OpenTurnView => new OpenTurnView(
				$turn->id()->toString(),
				$turn->projectId()->toString(),
				$turn->projectKey(),
				$turn->jobId(),
				$turn->provider(),
				$turn->purpose()->value,
				$turn->status()->value,
				self::lastAction($turn->progress()),
				$turn->queuedAt(),
				$turn->startedAt(),
			), $this->turns->open()),
			array_values(array_filter(array_map(static fn (Turn $turn): ?EndedTurnView => null === $turn->endedAt() ? null : new EndedTurnView(
				$turn->projectKey(),
				$turn->provider(),
				$turn->endedAt(),
				$turn->totalTokens(),
				TurnStatus::Failed === $turn->status(),
			), $this->turns->endedSince($query->since)))),
		);
	}

	private static function lastAction(string $progress): ?string
	{
		$lines = array_values(array_filter(array_map(trim(...), explode("\n", $progress)), static fn (string $line): bool => '' !== $line));

		return [] === $lines ? null : $lines[\count($lines) - 1];
	}
}
