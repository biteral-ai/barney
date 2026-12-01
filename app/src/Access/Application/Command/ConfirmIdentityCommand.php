<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Access, Application: the signed-in person confirms who they are, with the code their
 * authenticator shows now (their password instead, on an installation that asks for no code),
 * before something that could hand Barney over or lose data: connecting another bucket, changing
 * the backups' passphrase, restoring, inviting someone, removing a project. A stolen session
 * alone cannot (docs/decisions/2026-11-30-confirming-with-the-code.md).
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
