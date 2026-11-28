<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: removes a folder. Its jobs stay, out of any folder.
 */
final readonly class RemoveFolderCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $folderId,
	) {
	}
}
