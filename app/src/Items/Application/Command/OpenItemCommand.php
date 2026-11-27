<?php

declare(strict_types=1);

namespace App\Items\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Items, Application: open a new item in a project. Answers with its id.
 */
final readonly class OpenItemCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $title,
		public string $source,
	) {
	}
}
