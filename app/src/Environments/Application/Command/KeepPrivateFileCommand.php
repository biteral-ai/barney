<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: a file the project needs that is not in its repository, to keep
 * (sealed) and put in the clone at the next step (docs/decisions/2026-12-01-private-files.md); it
 * replaces the one kept at the same path. Refused while a step runs.
 */
final readonly class KeepPrivateFileCommand implements Command
{
	public function __construct(
		public string $project,
		public string $path,
		#[\SensitiveParameter]
		public string $contents,
	) {
	}
}
