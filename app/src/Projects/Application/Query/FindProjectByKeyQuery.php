<?php

declare(strict_types=1);

namespace App\Projects\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Projects, Application: the project with this key. Answers with a ProjectView, or throws
 * NotFound.
 */
final readonly class FindProjectByKeyQuery implements Query
{
	public function __construct(public string $key)
	{
	}
}
