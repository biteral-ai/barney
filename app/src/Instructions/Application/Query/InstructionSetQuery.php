<?php

declare(strict_types=1);

namespace App\Instructions\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Instructions, Application: what one project's turns get from Barney.
 */
final readonly class InstructionSetQuery implements Query
{
	public function __construct(public string $project)
	{
	}
}
