<?php

declare(strict_types=1);

namespace App\Access\Application\Port;

/**
 * Access, Application port: turns a password into the hash that is stored. Checking a password
 * at sign-in is the security layer's own work and does not go through here.
 */
interface PasswordHasher
{
	public function hash(#[\SensitiveParameter] string $password): string;
}
