<?php

declare(strict_types=1);

namespace App\Access\Application\Port;

/**
 * Access, Application port: the authenticator codes already used, by whom. A code works once,
 * whatever it was used for: the one typed to sign in confirms nothing afterwards, and a code that
 * confirmed one action confirms no other, for as long as it would still be accepted.
 */
interface UsedCodes
{
	/**
	 * Marks the code as used by this person. False when they used it already: it is then refused.
	 */
	public function spend(string $email, #[\SensitiveParameter] string $code): bool;
}
