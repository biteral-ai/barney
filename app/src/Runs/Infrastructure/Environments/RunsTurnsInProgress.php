<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Environments;

use App\Environments\Application\Port\TurnsInProgress;
use App\Runs\Domain\Turn\TurnRepository;

/**
 * Runs, Infrastructure: Environments' TurnsInProgress, answered from the turns.
 */
final readonly class RunsTurnsInProgress implements TurnsInProgress
{
	public function __construct(private TurnRepository $turns)
	{
	}

	public function isRunning(string $projectKey): bool
	{
		return $this->turns->anyRunningIn($projectKey);
	}
}
