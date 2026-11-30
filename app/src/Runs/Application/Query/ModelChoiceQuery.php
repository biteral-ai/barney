<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Runs, Application: the models a turn of this project can run on, for the box's model switch.
 * Answers Providers' ModelsView: empty when the project has no environment or provider yet.
 */
final readonly class ModelChoiceQuery implements Query
{
	public function __construct(public string $projectKey)
	{
	}
}
