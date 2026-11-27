<?php

declare(strict_types=1);

namespace App\Instructions\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Instructions, Application: write an instruction file, or replace its text. The scope is
 * `global` or a project's key.
 */
final readonly class WriteInstructionCommand implements Command
{
	public function __construct(
		public string $scope,
		public string $kind,
		public string $name,
		public string $body,
		public ?string $description = null,
	) {
	}
}
