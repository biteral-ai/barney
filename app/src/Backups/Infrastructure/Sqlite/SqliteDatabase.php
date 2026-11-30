<?php

declare(strict_types=1);

namespace App\Backups\Infrastructure\Sqlite;

use App\Backups\Application\Port\Database;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Backups, Infrastructure: Database for Barney's SQLite file.
 *
 * A snapshot is `VACUUM INTO` on a connection of its own (never Doctrine's, which a command may
 * hold in a transaction): SQLite writes a consistent copy while others keep reading and writing.
 * A restored database is prepared in the live one's folder (so putting it in place is a rename,
 * atomic), checked, and stripped of queued work; putting it in place closes this process's
 * connection, removes the old write-ahead log (which belongs to the old file) and runs the
 * migrations.
 */
final readonly class SqliteDatabase implements Database
{
	public function __construct(
		private Connection $connection,
		#[Autowire('%kernel.project_dir%')]
		private string $projectDir,
	) {
	}

	public function snapshot(): string
	{
		$copy = $this->path().'.snapshot-'.bin2hex(random_bytes(6));
		try {
			$pdo = new \PDO('sqlite:'.$this->path());
			$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
			$pdo->exec('PRAGMA busy_timeout = 10000');
			$pdo->exec('VACUUM INTO '.$pdo->quote($copy));
			$pdo = null;
			$bytes = file_get_contents($copy);
			if (false === $bytes) {
				throw new \RuntimeException('The database copy could not be read.');
			}

			return $bytes;
		} catch (\PDOException $failed) {
			throw new \RuntimeException('The database could not be copied: '.$failed->getMessage());
		} finally {
			if (is_file($copy)) {
				unlink($copy);
			}
		}
	}

	public function schemaVersion(): string
	{
		if (false === $this->connection->fetchOne("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'doctrine_migration_versions'")) {
			return 'none';
		}
		$version = $this->connection->fetchOne('SELECT MAX(version) FROM doctrine_migration_versions');

		return \is_string($version) ? $version : 'none';
	}

	public function prepare(string $bytes): string
	{
		$prepared = $this->path().'.restoring-'.bin2hex(random_bytes(6));
		if (false === file_put_contents($prepared, $bytes)) {
			throw new \RuntimeException('The backup\'s database could not be written next to the live one.');
		}
		try {
			$pdo = new \PDO('sqlite:'.$prepared);
			$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
			$check = $pdo->query('PRAGMA integrity_check');
			$result = false;
			if (false !== $check) {
				$result = $check->fetchColumn();
				$check->closeCursor();
			}
			if ('ok' !== $result) {
				throw new \RuntimeException('The backup\'s database is damaged.');
			}
			$listing = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'");
			$tables = [];
			if (false !== $listing) {
				$tables = $listing->fetchAll(\PDO::FETCH_COLUMN);
				$listing->closeCursor();
			}
			foreach (['projects_project', 'access_person'] as $needed) {
				if (!\in_array($needed, $tables, true)) {
					throw new \RuntimeException('That is not a Barney database (it has no '.$needed.' table).');
				}
			}
			if (\in_array('messenger_messages', $tables, true)) {
				$pdo->exec('DELETE FROM messenger_messages');
			}
			// Work under way when the backup was made cannot go on: nothing will follow it.
			if (\in_array('runs_turn', $tables, true)) {
				$closed = $pdo->prepare("UPDATE runs_turn SET status = 'failed', failure = :why, ended_at = :now WHERE status IN ('queued', 'running')");
				$closed->execute(['why' => 'Barney was restored from a backup made while this turn was under way.', 'now' => gmdate('Y-m-d H:i:s')]);
			}
			if (\in_array('environments_environment', $tables, true)) {
				$pdo->exec('UPDATE environments_environment SET activity = NULL');
			}
			$pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
			$pdo = null;
		} catch (\PDOException $failed) {
			$this->discard($prepared);
			throw new \RuntimeException('The backup\'s database could not be opened: '.$failed->getMessage());
		} catch (\RuntimeException $refused) {
			$this->discard($prepared);
			throw $refused;
		}

		return $prepared;
	}

	public function migrate(string $prepared): void
	{
		$migrate = new Process(['php', 'bin/console', 'doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration'], $this->projectDir, ['DATABASE_URL' => 'sqlite:///'.$prepared], null, 300);
		$migrate->run();
		if (!$migrate->isSuccessful()) {
			throw new \RuntimeException('The backup\'s database could not be brought up to date; nothing was restored: '.trim($migrate->getErrorOutput()));
		}
		$pdo = new \PDO('sqlite:'.$prepared);
		$pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
		$pdo = null;
	}

	public function replace(string $prepared): void
	{
		$live = $this->path();
		$this->connection->close();
		foreach (['-wal', '-shm'] as $suffix) {
			if (is_file($live.$suffix)) {
				unlink($live.$suffix);
			}
		}
		if (!rename($prepared, $live)) {
			throw new \RuntimeException('The backup\'s database could not be put in place.');
		}
	}

	public function discard(string $prepared): void
	{
		foreach (['', '-wal', '-shm'] as $suffix) {
			if (is_file($prepared.$suffix)) {
				unlink($prepared.$suffix);
			}
		}
	}

	private function path(): string
	{
		$path = $this->connection->getParams()['path'] ?? null;
		if (!\is_string($path) || '' === $path) {
			throw new \RuntimeException('Backups need Barney\'s SQLite database file.');
		}

		return $path;
	}
}
