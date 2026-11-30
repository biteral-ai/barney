<?php

declare(strict_types=1);

namespace App\Backups\Application;

use App\Backups\Application\Command\BackupOutcome;
use App\Backups\Application\Port\BackupCipher;
use App\Backups\Application\Port\Database;
use App\Backups\Application\Port\InstallationKey;
use App\Backups\Domain\BackupName;
use App\Backups\Domain\Plan\BackupPlanRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Time\Clock;
use App\Storage\Application\Command\DeleteFileCommand;
use App\Storage\Application\Command\PutFileCommand;
use App\Storage\Application\Query\FilesView;
use App\Storage\Application\Query\ListFilesQuery;

/**
 * Backups, Application: makes a backup now, outside any transaction: the files travel to the
 * bucket while the workers keep writing, and the plan is written in short saves of its own
 * (started before, the outcome after), never in one transaction held across the upload, which
 * SQLite would refuse once another writer had committed. Called by the work that the schedule and
 * the settings screen queue (RunBackupWork), and by `barney:backups:run`.
 *
 * A backup is a folder named after its moment (BackupName) holding the database (a consistent copy,
 * gzipped, then encrypted and bound to the backup's name and manifest: BackupCipher), the
 * installation's key encrypted with the backups passphrase, and a manifest. The plan
 * is only written once the files are in the bucket, so the database is never held while they
 * travel.
 */
final readonly class BackupRun
{
	public function __construct(
		private BackupPlanRepository $plans,
		private Database $database,
		private InstallationKey $key,
		private BackupCipher $cipher,
		private CommandBus $commands,
		private QueryBus $queries,
		private Clock $clock,
	) {
	}

	public function run(): BackupOutcome
	{
		$plan = $this->plans->get();
		$now = $this->clock->now();
		$name = BackupName::at($now);
		$plan->started($now);
		$this->plans->save($plan);
		try {
			$protectedKey = $plan->protectedKey() ?? throw new \RuntimeException('Set the backups passphrase first: a backup cannot be restored without it.');
			$compressed = gzencode($this->database->snapshot(), 6);
			if (false === $compressed) {
				throw new \RuntimeException('The database copy could not be compressed.');
			}
			$manifest = (string) json_encode(['format' => BackupFiles::FORMAT, 'app' => 'Barney', 'createdAt' => $now->format(\DATE_ATOM), 'schema' => $this->database->schemaVersion()], \JSON_PRETTY_PRINT);
			$database = $this->cipher->seal($compressed, $this->key->current(), BackupFiles::associated($name->value, $manifest));
			$this->commands->dispatch(new PutFileCommand(BackupFiles::FOLDER, $name->value.'/'.BackupFiles::DATABASE, $database, 'application/gzip'));
			$this->commands->dispatch(new PutFileCommand(BackupFiles::FOLDER, $name->value.'/'.BackupFiles::KEY, $protectedKey, 'application/json'));
			$this->commands->dispatch(new PutFileCommand(BackupFiles::FOLDER, $name->value.'/'.BackupFiles::MANIFEST, $manifest, 'application/json'));
			$removed = $this->prune($plan->keep());
			$report = 'Backed up '.self::size(\strlen($database)).' of database'.(0 === $removed ? '.' : '; removed '.$removed.' older '.(1 === $removed ? 'backup.' : 'backups.'));
			$plan->succeeded($name->value, $report);
			$this->plans->save($plan);

			return new BackupOutcome(true, $report, $name->value);
		} catch (DomainException|\RuntimeException|\InvalidArgumentException $failure) {
			$plan->failed($failure->getMessage());
			$this->plans->save($plan);

			return new BackupOutcome(false, $failure->getMessage());
		}
	}

	/**
	 * Removes the oldest backups beyond the newest `keep`. Only folders named as backups are ever
	 * touched.
	 *
	 * @return int how many were removed
	 */
	private function prune(?int $keep): int
	{
		if (null === $keep) {
			return 0;
		}
		$backups = BackupFiles::group($this->queries->ask(new ListFilesQuery(BackupFiles::FOLDER), FilesView::class)->files);
		$removed = 0;
		foreach (\array_slice($backups, $keep) as $backup) {
			foreach ($backup['files'] as $file) {
				$this->commands->dispatch(new DeleteFileCommand(BackupFiles::FOLDER, $backup['name'].'/'.$file));
			}
			++$removed;
		}

		return $removed;
	}

	public static function size(int $bytes): string
	{
		return $bytes < 1024 * 1024 ? round($bytes / 1024).' KB' : round($bytes / 1024 / 1024, 1).' MB';
	}
}
