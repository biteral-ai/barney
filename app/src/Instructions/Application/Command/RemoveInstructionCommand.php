<?php

declare(strict_types=1);

namespace App\Instructions\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Instructions, Application: remove an instruction file. Answers whether there was one.
 */
final readonly class RemoveInstructionCommand implements Command
{
	public function __construct(
		public string $scope,
		public string $kind,
		public string $name,
	) {
	}
}
