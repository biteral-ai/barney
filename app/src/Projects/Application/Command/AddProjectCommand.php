<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Projects, Application: add a project. Answers with its new id.
 */
final readonly class AddProjectCommand implements Command
{
	public function __construct(
		public string $key,
		public string $name,
	) {
	}
}
