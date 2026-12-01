<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Projects, Application: give a project another name. Its key (in its addresses, its container's
 * name) stays.
 */
final readonly class RenameProjectCommand implements Command
{
	public function __construct(
		public string $projectKey,
		public string $name,
	) {
	}
}
