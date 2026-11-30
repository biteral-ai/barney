<?php

declare(strict_types=1);

namespace App\Access\Application\Port;

/**
 * Access, Application port: turns a password into the hash that is stored, and checks one against
 * it when a signed-in person confirms who they are (ConfirmIdentityCommand). Checking a password at
 * sign-in is the security layer's own work and does not go through here.
 */
interface PasswordHasher
{
	public function hash(#[\SensitiveParameter] string $password): string;

	public function verify(string $hash, #[\SensitiveParameter] string $password): bool;
}
