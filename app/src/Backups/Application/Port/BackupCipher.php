<?php

declare(strict_types=1);

namespace App\Backups\Application\Port;

/**
 * Backups, Application port: encrypts a backup's database so that the bucket holds nothing
 * readable, and authenticates it with what belongs to it (its name, its manifest), so that a
 * database swapped in, cut short or moved to another backup is refused before anything changes.
 * The key comes from the installation's key, which only the backup's passphrase opens.
 */
interface BackupCipher
{
	/**
	 * @param string $associated what the database belongs to: refused at opening if it differs
	 */
	public function seal(#[\SensitiveParameter] string $plain, #[\SensitiveParameter] string $installationKey, string $associated): string;

	/**
	 * @throws BackupDamaged when the database was changed, cut, or belongs elsewhere
	 */
	public function open(string $sealed, #[\SensitiveParameter] string $installationKey, string $associated): string;
}
