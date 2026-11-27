<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Runs, Application: an item's turns, within its project only.
 */
final readonly class ItemTurnsQuery implements Query
{
	public function __construct(
		public string $projectId,
		public string $itemId,
	) {
	}
}
