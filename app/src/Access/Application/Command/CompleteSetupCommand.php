<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Access, Application: finish the setup an invitation started: set the password and the
 * authenticator. Answers with the recovery codes, which are shown once and stored only as
 * fingerprints.
 */
final readonly class CompleteSetupCommand implements Command
{
	public function __construct(
		#[\SensitiveParameter]
		public string $token,
		#[\SensitiveParameter]
		public string $password,
		#[\SensitiveParameter]
		public string $authenticatorSecret,
		public string $code,
	) {
	}
}
