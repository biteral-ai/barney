<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: creates a folder for a project's jobs. Answers with its id.
 */
final readonly class CreateFolderCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $name,
	) {
	}
}
