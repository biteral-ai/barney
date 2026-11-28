<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: renames a folder.
 */
final readonly class RenameFolderCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $folderId,
		public string $name,
	) {
	}
}
