<?php

declare(strict_types=1);

namespace App\Conversations\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Conversations, Application: an item's conversation, within its project only.
 */
final readonly class ThreadQuery implements Query
{
	public function __construct(
		public string $projectId,
		public string $itemId,
	) {
	}
}
