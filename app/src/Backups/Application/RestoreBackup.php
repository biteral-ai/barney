<?php

declare(strict_types=1);

namespace App\Backups\Application;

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
 * 2. fetches the backup and opens its key with the passphrase (nothing changes if it is wrong);
 * 3. prepares its database next to the live one and checks it;
 * 4. turns maintenance on, puts the database in place, brings its schema up to date and makes its
 *    key the installation's;
 * 5. has the workers start again on it, and turns maintenance off.
 */
final readonly class RestoreBackup
{
	public const string CONFIRMATION = 'RESTORE';

	public function __construct(
		private QueryBus $queries,
		private KeyProtection $protection,
		private Database $database,
		private InstallationKey $key,
		private Maintenance $maintenance,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the confirmation is not exactly RESTORE, or the name is not a backup's
	 * @throws WrongPassphrase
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
		$manifest = json_decode($this->file($name, BackupFiles::MANIFEST), true);
		if (!\is_array($manifest) || BackupFiles::FORMAT !== ($manifest['format'] ?? null)) {
			throw new \RuntimeException('This backup was made in a form this Barney does not read.');
		}
		$key = $this->protection->unprotect($this->file($name, BackupFiles::KEY), $passphrase);
		$bytes = gzdecode($this->file($name, BackupFiles::DATABASE));
		if (false === $bytes) {
			throw new \RuntimeException('The backup\'s database could not be decompressed.');
		}
		$prepared = $this->database->prepare($bytes);
		$this->maintenance->begin();
		try {
			$this->database->replace($prepared);
			if ($key !== $this->key->current()) {
				$this->key->replace($key);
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
