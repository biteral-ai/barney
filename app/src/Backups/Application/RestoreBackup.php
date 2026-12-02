<?php

declare(strict_types=1);

namespace App\Backups\Application;

use App\Backups\Application\Port\BackupCipher;
use App\Backups\Application\Port\BackupDamaged;
use App\Backups\Application\Port\Database;
use App\Backups\Application\Port\InstallationKey;
use App\Backups\Application\Port\KeyProtection;
use App\Backups\Application\Port\Maintenance;
use App\Backups\Application\Port\WrongPassphrase;
use App\Backups\Domain\BackupName;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Storage\Application\Query\FileQuery;
use App\Storage\Application\Query\FileView;

/**
 * Backups, Application: puts the installation back as it was when a backup was made. Everything
 * done since is lost: jobs, conversations, settings, people.
 *
 * Not a command on the command bus on purpose: that bus wraps each command in a transaction on the
 * very database this replaces. It is called by Presentation (the Backups settings screen and
 * `barney:backups:restore`) and runs in order:
 * 1. checks the confirmation: the person typed RESTORE;
 * 2. fetches the backup, opens its key with the passphrase, and its database with that key, which
 *    also proves the database is the one made with this manifest under this name (nothing changes
 *    if either fails; a backup of the first format, not encrypted, is only decompressed);
 * 3. prepares its database next to the live one, checks it, closes the work it had under way, and
 *    brings its schema up to date (a migration that fails changes nothing);
 * 4. turns maintenance on, makes its key the installation's and puts the database in place (the
 *    key is put back if the database cannot be);
 * 5. has the workers start again on it, and turns maintenance off.
 */
final readonly class RestoreBackup
{
	public const string CONFIRMATION = 'RESTORE';

	public function __construct(
		private QueryBus $queries,
		private KeyProtection $protection,
		private BackupCipher $cipher,
		private Database $database,
		private InstallationKey $key,
		private Maintenance $maintenance,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the confirmation is not exactly RESTORE, or the name is not a backup's
	 * @throws WrongPassphrase
	 * @throws BackupDamaged             when the database was changed, cut or moved from another backup
	 * @throws NotFound                  when the backup is not in the bucket, or is missing a file
	 * @throws DomainException           when no bucket is connected, or it refuses
	 * @throws \RuntimeException         when the backup's database is not whole, or cannot be put in place
	 */
	public function restore(string $name, #[\SensitiveParameter] string $passphrase, string $confirmation): void
	{
		if (self::CONFIRMATION !== $confirmation) {
			throw new \InvalidArgumentException('Type RESTORE, in capitals, to confirm.');
		}
		$name = BackupName::fromString($name)->value;
		$manifestBytes = $this->file($name, BackupFiles::MANIFEST);
		$manifest = json_decode($manifestBytes, true);
		$format = \is_array($manifest) ? ($manifest['format'] ?? null) : null;
		// The one form read is the encrypted one: what a manifest says can never switch the check of
		// the database off (the manifest is the bucket's to rewrite).
		if (BackupFiles::FORMAT !== $format) {
			throw new BackupDamaged('This backup was made in a form this Barney does not read.');
		}
		$key = $this->protection->unprotect($this->file($name, BackupFiles::KEY), $passphrase);
		$database = $this->cipher->open($this->file($name, BackupFiles::DATABASE), $key, BackupFiles::associated($name, $manifestBytes));
		$bytes = gzdecode($database, BackupFiles::MAX_DATABASE_BYTES);
		if (false === $bytes) {
			throw new \RuntimeException('The backup\'s database could not be decompressed.');
		}
		$prepared = $this->database->prepare($bytes);
		try {
			$this->database->migrate($prepared);
		} catch (\RuntimeException $failed) {
			$this->database->discard($prepared);
			throw $failed;
		}
		$this->maintenance->begin();
		try {
			// The key first, put back if the database cannot follow: the live database and the key
			// that opens its secrets always change together.
			$current = $this->key->current();
			if ($key !== $current) {
				$this->key->replace($key);
			}
			try {
				$this->database->replace($prepared);
			} catch (\RuntimeException $failed) {
				if ($key !== $current) {
					$this->key->replace($current);
				}
				throw $failed;
			}
			$this->maintenance->restartWorkers();
		} finally {
			$this->database->discard($prepared);
			$this->maintenance->end();
		}
	}

	private function file(string $name, string $file): string
	{
		return $this->queries->ask(new FileQuery(BackupFiles::FOLDER, $name.'/'.$file), FileView::class)->body;
	}
}
