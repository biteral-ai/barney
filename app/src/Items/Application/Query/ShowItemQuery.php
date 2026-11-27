<?php

declare(strict_types=1);

namespace App\Items\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Items, Application: one item of one project. Answers with an ItemView, or throws NotFound
 * when the item does not exist or belongs to another project.
 */
final readonly class ShowItemQuery implements Query
{
	public function __construct(
		public string $projectId,
		public string $itemId,
	) {
	}
}
