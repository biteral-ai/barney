<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Environments, Application: a project's environment, asking its host whether the container runs
 * unless `askHost` is false (a page refreshing itself every two seconds does not show it, and must
 * not wait on the host each time).
 */
final readonly class ShowEnvironmentQuery implements Query
{
	public function __construct(
		public string $project,
		public bool $askHost = true,
	) {
	}
}
