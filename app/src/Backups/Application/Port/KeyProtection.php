<?php

declare(strict_types=1);

namespace App\Backups\Application\Port;

/**
 * Backups, Application port: the installation's key, encrypted with a passphrase a person chose,
 * so a backup can carry it and only that person can use it.
 */
interface KeyProtection
{
	public function protect(#[\SensitiveParameter] string $key, #[\SensitiveParameter] string $passphrase): string;

	/**
	 * @throws WrongPassphrase
	 */
	public function unprotect(string $protected, #[\SensitiveParameter] string $passphrase): string;
}
