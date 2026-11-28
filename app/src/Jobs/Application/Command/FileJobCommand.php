<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: puts a job in one of its project's folders, or out of any (no folder).
 */
final readonly class FileJobCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $jobId,
		public ?string $folderId,
	) {
	}
}
