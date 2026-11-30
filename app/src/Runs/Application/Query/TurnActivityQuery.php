<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Runs, Application: what the agents are doing now, in every project, and the tokens of the turns
 * that ended since `since`. Answers with a TurnActivityView.
 */
final readonly class TurnActivityQuery implements Query
{
	public function __construct(public \DateTimeImmutable $since)
	{
	}
}
