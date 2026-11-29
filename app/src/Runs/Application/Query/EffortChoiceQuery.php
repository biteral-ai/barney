<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Runs, Application: the efforts a turn of this project can run at, for the box's effort switch.
 * Answers Providers' EffortLevelsView: empty when the project has no environment or provider yet,
 * or its program has no effort setting.
 */
final readonly class EffortChoiceQuery implements Query
{
	public function __construct(public string $projectKey)
	{
	}
}
