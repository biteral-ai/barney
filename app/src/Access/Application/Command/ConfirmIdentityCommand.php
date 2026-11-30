<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Access, Application: the signed-in person confirms who they are, with their password and the
 * authenticator's code, before something that could hand Barney over: connecting another bucket,
 * changing the backups' passphrase, restoring, inviting someone. A stolen session alone cannot.
 */
final readonly class ConfirmIdentityCommand implements Command
{
	public function __construct(
		public string $email,
		#[\SensitiveParameter]
		public string $password,
		#[\SensitiveParameter]
		public string $code,
	) {
	}
}
