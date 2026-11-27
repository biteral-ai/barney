<?php

declare(strict_types=1);

namespace App\Instructions\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Instructions, Application: the files of one scope (`global` or a project's key).
 */
final readonly class ListInstructionsQuery implements Query
{
	public function __construct(public string $scope)
	{
	}
}
