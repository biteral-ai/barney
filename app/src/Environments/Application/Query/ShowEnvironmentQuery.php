<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Environments, Application: a project's environment. Whether its container runs comes from the
 * figures the sampler keeps (never from the host: no page waits on one), unknown while it has none.
 */
final readonly class ShowEnvironmentQuery implements Query
{
	public function __construct(public string $project)
	{
	}
}
