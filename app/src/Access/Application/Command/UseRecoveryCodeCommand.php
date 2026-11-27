<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Access, Application: spend one of a person's recovery codes. Answers whether the person held
 * it; a spent code never works again.
 */
final readonly class UseRecoveryCodeCommand implements Command
{
	public function __construct(
		public string $personId,
		#[\SensitiveParameter]
		public string $code,
	) {
	}
}
