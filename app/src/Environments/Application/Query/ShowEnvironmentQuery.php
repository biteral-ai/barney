<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Environments, Application: a project's environment, asking its host whether the container runs.
 */
final readonly class ShowEnvironmentQuery implements Query
{
	public function __construct(public string $project)
	{
	}
}
