<?php

declare(strict_types=1);

namespace App\Shared\Application\Port;

/**
 * Shared kernel, Application port: keeps secrets unreadable in the database.
 *
 * Everything secret Barney must store (an authenticator secret, later a host's private key or a
 * provider's credential) goes through encrypt(); everything it only needs to recognise later (a
 * setup link, a recovery code) goes through fingerprint(). Both depend on a key that lives in
 * Barney's environment, never in the database, so a copy of the database alone gives nothing.
 */
interface Secrets
{
	/**
	 * Encrypts a secret for storage. The same text encrypts differently each time.
	 */
	public function encrypt(string $plain): string;

	/**
	 * @throws \RuntimeException when the text was not encrypted with this installation's key, or was altered
	 */
	public function decrypt(string $encrypted): string;

	/**
	 * A keyed fingerprint: the same text always gives the same fingerprint, the text cannot be
	 * recovered from it, and nobody without the key can compute it.
	 */
	public function fingerprint(string $plain): string;
}
