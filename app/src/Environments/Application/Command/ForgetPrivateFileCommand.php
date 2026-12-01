<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: a private file no longer to keep; the copy in the clone is deleted at
 * the next step. Refused while a step runs.
 */
final readonly class ForgetPrivateFileCommand implements Command
{
	public function __construct(
		public string $project,
		public string $path,
	) {
	}
}
