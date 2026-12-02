<?php

declare(strict_types=1);

namespace App\Tests\Backups;

use App\Backups\Application\BackupFiles;
use App\Backups\Application\BackupRun;
use App\Backups\Application\Command\BackupOutcome;
use App\Backups\Application\Command\PlanBackupsCommand;
use App\Backups\Application\Command\SetBackupPassphraseCommand;
use App\Backups\Application\Port\BackupCipher;
use App\Backups\Application\Port\BackupDamaged;
use App\Backups\Application\Port\Database;
use App\Backups\Application\Port\InstallationKey;
use App\Backups\Application\Port\KeyProtection;
use App\Backups\Application\Port\Maintenance;
use App\Backups\Application\Port\WrongPassphrase;
use App\Backups\Application\RestoreBackup;
use App\Backups\Infrastructure\Sqlite\SqliteDatabase;
use App\Projects\Application\Command\AddProjectCommand;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;
use App\Storage\Application\Command\ConnectStorageCommand;
use App\Storage\Application\Port\ObjectStore;
use App\Tests\Storage\InMemoryObjectStore;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects backups and restoring, with S3 replaced by a bucket in memory: a backup is the database
 * (a consistent copy, a whole Barney database), the installation's key that only the passphrase
 * opens, and a manifest, in its own folder; the oldest beyond what is kept are removed; without a
 * bucket a backup fails and says why, recorded. A restore refuses without RESTORE typed out and
 * with the wrong passphrase, changing nothing; otherwise it prepares the database, turns maintenance
 * on, puts it in place, makes the backup's key the installation's, starts the workers again, and
 * turns maintenance off.
 */
final class BackupAndRestoreTest extends KernelTestCase
{
	use FreshDatabase;

	private const string PASSPHRASE = 'correct horse battery staple';

	private CommandBus $commands;

	private InMemoryObjectStore $store;

	private \DateTimeImmutable $now;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$this->store = new InMemoryObjectStore();
		$container->set(ObjectStore::class, $this->store);
		$this->now = new \DateTimeImmutable('2026-11-28 10:00:00 UTC');
		$test = $this;
		$container->set(Clock::class, new class($test) implements Clock {
			public function __construct(private BackupAndRestoreTest $test)
			{
			}

			public function now(): \DateTimeImmutable
			{
				return $this->test->now();
			}
		});
		$this->commands = $container->get(CommandBus::class);
		$this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
	}

	public function now(): \DateTimeImmutable
	{
		return $this->now;
	}

	public function testOnlyWhoeverKnowsThePassphraseCanReplaceIt(): void
	{
		$this->commands->dispatch(new SetBackupPassphraseCommand(self::PASSPHRASE, self::PASSPHRASE));
		$another = 'another long passphrase of mine';

		try {
			$this->commands->dispatch(new SetBackupPassphraseCommand($another, $another, 'not the passphrase in use'));
			self::fail('A session alone cannot point the backups at a passphrase of its own');
		} catch (WrongPassphrase) {
		}
		$this->commands->dispatch(new SetBackupPassphraseCommand($another, $another, self::PASSPHRASE));

		$this->expectException(WrongPassphrase::class);
		$this->commands->dispatch(new SetBackupPassphraseCommand(self::PASSPHRASE, self::PASSPHRASE, self::PASSPHRASE));
	}

	public function testWithoutABucketABackupFailsAndSaysWhy(): void
	{
		$this->commands->dispatch(new SetBackupPassphraseCommand(self::PASSPHRASE, self::PASSPHRASE));

		$outcome = $this->backUp();

		self::assertFalse($outcome->succeeded);
		self::assertStringContainsString('No storage is connected', $outcome->report);
	}

	public function testABackupHoldsTheDatabaseTheProtectedKeyAndAManifest(): void
	{
		$this->connect();
		$this->commands->dispatch(new SetBackupPassphraseCommand(self::PASSPHRASE, self::PASSPHRASE));

		$outcome = $this->backUp();

		self::assertTrue($outcome->succeeded, $outcome->report);
		self::assertSame('2026-11-28-100000', $outcome->backup);
		$folder = 'barney/backups/2026-11-28-100000/';
		self::assertSame([$folder.BackupFiles::DATABASE, $folder.BackupFiles::KEY, $folder.BackupFiles::MANIFEST], $this->store->keys());

		self::assertFalse(gzdecode($this->store->objects[$folder.BackupFiles::DATABASE]['body']), 'The bucket holds nothing readable');
		$installationKey = self::getContainer()->get(InstallationKey::class)->current();
		$database = gzdecode(self::getContainer()->get(BackupCipher::class)->open($this->store->objects[$folder.BackupFiles::DATABASE]['body'], $installationKey, BackupFiles::associated('2026-11-28-100000', $this->store->objects[$folder.BackupFiles::MANIFEST]['body'])));
		self::assertIsString($database);
		$file = tempnam(sys_get_temp_dir(), 'backup');
		file_put_contents($file, $database);
		$listing = new \PDO('sqlite:'.$file)->query('SELECT name FROM projects_project');
		self::assertNotFalse($listing);
		$projects = $listing->fetchAll(\PDO::FETCH_COLUMN);
		unlink($file);
		self::assertSame(['Litmind'], $projects, 'The database copy is whole');

		$key = self::getContainer()->get(KeyProtection::class)->unprotect($this->store->objects[$folder.BackupFiles::KEY]['body'], self::PASSPHRASE);
		self::assertSame(self::getContainer()->get(InstallationKey::class)->current(), $key, 'The passphrase opens the installation\'s key');
		self::assertStringNotContainsString($key, $this->store->objects[$folder.BackupFiles::KEY]['body']);
	}

	public function testTheOldestBeyondWhatIsKeptAreRemoved(): void
	{
		$this->connect();
		$this->commands->dispatch(new SetBackupPassphraseCommand(self::PASSPHRASE, self::PASSPHRASE));
		$this->commands->dispatch(new PlanBackupsCommand(true, 'hourly', 2));

		foreach (['10:00', '11:00', '12:00'] as $hour) {
			$this->now = new \DateTimeImmutable('2026-11-28 '.$hour.':00 UTC');
			self::assertTrue($this->backUp()->succeeded);
		}

		$folders = array_values(array_unique(array_map(static fn (string $key): string => explode('/', $key)[2], $this->store->keys())));
		self::assertSame(['2026-11-28-110000', '2026-11-28-120000'], $folders);
	}

	public function testARestoreRefusesWithoutConfirmationOrWithTheWrongPassphrase(): void
	{
		$steps = $this->standIns();
		$this->connect();
		$this->commands->dispatch(new SetBackupPassphraseCommand(self::PASSPHRASE, self::PASSPHRASE));
		$this->backUp();
		$restore = self::getContainer()->get(RestoreBackup::class);

		try {
			$restore->restore('2026-11-28-100000', self::PASSPHRASE, 'restore');
			self::fail('A restore went ahead without RESTORE typed out');
		} catch (\InvalidArgumentException) {
		}
		try {
			$restore->restore('2026-11-28-100000', 'not the passphrase at all', 'RESTORE');
			self::fail('A restore went ahead with the wrong passphrase');
		} catch (WrongPassphrase) {
		}
		self::assertSame([], $steps->taken, 'Nothing changed');
	}

	public function testABackupChangedInTheBucketIsRefused(): void
	{
		$steps = $this->standIns();
		$this->connect();
		$this->commands->dispatch(new SetBackupPassphraseCommand(self::PASSPHRASE, self::PASSPHRASE));
		$this->backUp();
		$this->backUp(new \DateTimeImmutable('2026-11-28 11:00:00 UTC'));
		$restore = self::getContainer()->get(RestoreBackup::class);
		$first = 'barney/backups/2026-11-28-100000/';
		$second = 'barney/backups/2026-11-28-110000/';
		$original = $this->store->objects[$first.BackupFiles::DATABASE]['body'];

		$this->replaceBody($first.BackupFiles::DATABASE, $this->store->objects[$second.BackupFiles::DATABASE]['body']);
		$this->refused($restore, 'A database moved in from another backup');
		$this->replaceBody($first.BackupFiles::DATABASE, substr($original, 0, -40));
		$this->refused($restore, 'A database cut short');
		$this->replaceBody($first.BackupFiles::DATABASE, $original);
		$this->replaceBody($first.BackupFiles::MANIFEST, str_replace('"schema"', '"schema" ', $this->store->objects[$first.BackupFiles::MANIFEST]['body']));
		$this->refused($restore, 'A manifest changed');
		// A manifest rewritten to say the database is not encrypted, beside a database of someone's making.
		$this->replaceBody($first.BackupFiles::MANIFEST, (string) json_encode(['format' => 1, 'app' => 'Barney']));
		$this->replaceBody($first.BackupFiles::DATABASE, (string) gzencode('SQLite format 3'.str_repeat("\0", 100)));
		$this->refused($restore, 'A database nobody encrypted, behind a manifest saying so');
		self::assertSame([], $steps->taken, 'Nothing changed');
	}

	public function testWorkUnderWayInABackupIsClosedWhenItIsRestored(): void
	{
		$turn = Turn::queue(TurnId::generate(), ProjectId::generate(), 'litmind', 'job-1', 'claude', 'Why?', null, $this->now);
		$turn->start($this->now);
		self::getContainer()->get(TurnRepository::class)->add($turn);
		self::getContainer()->get(EntityManagerInterface::class)->flush();
		$database = self::getContainer()->get(Database::class);

		$prepared = $database->prepare($database->snapshot());
		try {
			$row = new \PDO('sqlite:'.$prepared)->query("SELECT status, failure FROM runs_turn WHERE id = '".$turn->id()->toString()."'");
			self::assertNotFalse($row);
			$restored = $row->fetch(\PDO::FETCH_ASSOC);
		} finally {
			$database->discard($prepared);
		}
		self::assertIsArray($restored);
		self::assertSame('failed', $restored['status'], 'Nothing will follow it once restored: it must not stay open');
		self::assertIsString($restored['failure']);
		self::assertStringContainsString('restored from a backup', $restored['failure']);
	}

	public function testARestorePutsTheBackupInPlaceUnderMaintenance(): void
	{
		$steps = $this->standIns();
		$this->connect();
		$this->commands->dispatch(new SetBackupPassphraseCommand(self::PASSPHRASE, self::PASSPHRASE));
		$this->backUp();
		$steps->key = base64_encode(str_repeat('n', 32));

		self::getContainer()->get(RestoreBackup::class)->restore('2026-11-28-100000', self::PASSPHRASE, 'RESTORE');

		self::assertSame(['prepare', 'migrate', 'maintenance on', 'key', 'replace', 'restart workers', 'discard', 'maintenance off'], $steps->taken, 'Migrated before anything changes; the key and the database change together');
	}

	private function replaceBody(string $key, string $body): void
	{
		$this->store->objects[$key] = ['body' => $body, 'contentType' => $this->store->objects[$key]['contentType']];
	}

	private function refused(RestoreBackup $restore, string $what): void
	{
		try {
			$restore->restore('2026-11-28-100000', self::PASSPHRASE, 'RESTORE');
			self::fail($what.' was restored');
		} catch (BackupDamaged) {
		}
	}

	private function backUp(?\DateTimeImmutable $at = null): BackupOutcome
	{
		if (null !== $at) {
			$this->now = $at;
		}

		return self::getContainer()->get(BackupRun::class)->run();
	}

	private function connect(): void
	{
		$this->commands->dispatch(new ConnectStorageCommand('other', 'http://storage:9000', 'us-east-1', '', 'barney', 'barney-dev', 'not-a-real-secret-but-long', true, 'barney'));
	}

	/**
	 * Replaces what a restore changes outside the database with stand-ins that only record the
	 * steps (the test database itself is not replaced; the backup is still prepared and checked by
	 * the real SQLite code). The installation's key is the stand-in's, which a test may change after
	 * the backup so the backup's key must be put back.
	 */
	private function standIns(): RestoreSteps
	{
		$steps = new RestoreSteps();
		$container = self::getContainer();
		$database = new SqliteDatabase($container->get(EntityManagerInterface::class)->getConnection(), (string) $container->getParameter('kernel.project_dir'));
		$container->set(Database::class, new class($steps, $database) implements Database {
			public function __construct(private RestoreSteps $steps, private Database $real)
			{
			}

			public function snapshot(): string
			{
				return $this->real->snapshot();
			}

			public function schemaVersion(): string
			{
				return $this->real->schemaVersion();
			}

			public function prepare(string $bytes): string
			{
				$this->steps->taken[] = 'prepare';
				$prepared = $this->real->prepare($bytes);
				$this->real->discard($prepared);

				return 'prepared';
			}

			public function migrate(string $prepared): void
			{
				$this->steps->taken[] = 'migrate';
			}

			public function replace(string $prepared): void
			{
				$this->steps->taken[] = 'replace';
			}

			public function discard(string $prepared): void
			{
				$this->steps->taken[] = 'discard';
			}
		});
		$container->set(InstallationKey::class, new class($steps) implements InstallationKey {
			public function __construct(private RestoreSteps $steps)
			{
			}

			public function current(): string
			{
				return $this->steps->key;
			}

			public function replace(string $key): void
			{
				$this->steps->taken[] = 'key';
			}
		});
		$container->set(Maintenance::class, new class($steps) implements Maintenance {
			public function __construct(private RestoreSteps $steps)
			{
			}

			public function begin(): void
			{
				$this->steps->taken[] = 'maintenance on';
			}

			public function end(): void
			{
				$this->steps->taken[] = 'maintenance off';
			}

			public function restartWorkers(): void
			{
				$this->steps->taken[] = 'restart workers';
			}
		});

		return $steps;
	}
}

/**
 * The steps a restore took, as the stand-ins saw them.
 */
final class RestoreSteps
{
	/** @var list<string> */
	public array $taken = [];

	public string $key = 'b29vb29vb29vb29vb29vb29vb29vb29vb29vb29vb28=';
}
