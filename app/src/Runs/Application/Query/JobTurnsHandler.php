<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Runs, Application: handles JobTurnsQuery. Another project's turns are never answered, even for
 * the right job id.
 */
#[AsQueryHandler]
final readonly class JobTurnsHandler
{
	public function __construct(private TurnRepository $turns)
	{
	}

	public function __invoke(JobTurnsQuery $query): JobTurnsView
	{
		$views = [];
		$total = 0;
		foreach ($this->turns->ofJob($query->jobId) as $turn) {
			if ($turn->projectId()->toString() !== $query->projectId) {
				continue;
			}
			$views[] = self::view($turn);
			$total += $turn->totalTokens();
		}

		return new JobTurnsView($views, $total);
	}

	public static function view(Turn $turn): TurnView
	{
		return new TurnView(
			$turn->id()->toString(),
			$turn->status()->value,
			'' === $turn->progress() ? [] : explode("\n", $turn->progress()),
			$turn->tokens(),
			$turn->totalTokens(),
			$turn->queuedAt(),
			$turn->startedAt(),
			$turn->endedAt(),
			$turn->failure(),
			$turn->purpose()->value,
		);
	}
}
