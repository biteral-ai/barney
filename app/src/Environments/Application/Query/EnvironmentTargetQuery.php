<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Environments, Application: where a project's turns run: its host, container and clone. Answers
 * an EnvironmentTarget once the repository is cloned.
 */
final readonly class EnvironmentTargetQuery implements Query
{
	public function __construct(public string $project)
	{
	}
}
