<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: open a new job in a project. Answers with its id.
 */
final readonly class OpenJobCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $title,
		public string $source,
	) {
	}
}
