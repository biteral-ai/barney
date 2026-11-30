<?php

declare(strict_types=1);

namespace App\Tests\Storage;

use App\Hosts\Application\Command\AddHostCommand;
use App\Hosts\Application\Command\RemoveHostImageCommand;
use App\Hosts\Application\Command\SetHostImageCommand;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostView;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Command\RemoveProjectLogoCommand;
use App\Projects\Application\Command\SetProjectLogoCommand;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Storage\Application\Command\ConnectStorageCommand;
use App\Storage\Application\Port\ObjectStore;
use App\Storage\Application\Port\StorageRefused;
use App\Storage\Application\Query\StorageStatusQuery;
use App\Storage\Application\Query\StorageStatusView;
use App\Storage\Domain\StorageNotConnected;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects the installation's bucket, with S3 replaced by a bucket in memory: a bucket is only
 * connected once Barney could write, read and remove a file in it, and its secret is stored
 * encrypted; each service is reached at its own address, built from what its form asks for, and
 * a service other than the one stored needs its own secret; a project's logo is the uploaded picture drawn again as WebP, kept in its folder under
 * the prefix, replacing (and removing) the previous one; without a bucket a logo is refused.
 */
final class BucketTest extends KernelTestCase
{
	use FreshDatabase;

	private CommandBus $commands;

	private QueryBus $queries;

	private InMemoryObjectStore $store;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$this->store = new InMemoryObjectStore();
		$container->set(ObjectStore::class, $this->store);
		$this->commands = $container->get(CommandBus::class);
		$this->queries = $container->get(QueryBus::class);
	}

	public function testABucketThatRefusesIsNotConnected(): void
	{
		$this->store->refuse = 'The service does not know this access key ID.';

		try {
			$this->connect();
			self::fail('A bucket that refused was connected');
		} catch (StorageRefused $refused) {
			self::assertStringContainsString('access key ID', $refused->getMessage());
		}
		self::assertFalse($this->queries->ask(new StorageStatusQuery(), StorageStatusView::class)->connected);
	}

	public function testABucketIsConnectedOnceCheckedAndItsSecretIsNotStoredPlain(): void
	{
		$this->connect();

		self::assertTrue($this->queries->ask(new StorageStatusQuery(), StorageStatusView::class)->connected);
		self::assertSame([], $this->store->keys(), 'The check file is removed');
		$stored = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT encrypted_secret FROM storage_connection');
		self::assertIsString($stored);
		self::assertStringNotContainsString('not-a-real-secret-but-long', $stored);
	}

	public function testALogoIsDrawnAgainAndTheOnesBeforeStayForTheBackups(): void
	{
		$this->connect();
		$project = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $project);

		$this->commands->dispatch(new SetProjectLogoCommand($project->toString(), self::png(40, 30, [200, 30, 30])));
		$first = $this->logo();
		self::assertNotNull($first);
		$stored = $this->store->objects['barney/project-logos/'.$first] ?? null;
		self::assertNotNull($stored, 'The logo is in its folder, under the prefix');
		self::assertSame('image/webp', $stored['contentType']);
		$size = getimagesizefromstring($stored['body']);
		self::assertIsArray($size);
		self::assertSame([512, 512, \IMAGETYPE_WEBP], [$size[0], $size[1], $size[2]], 'Drawn again square, as WebP');

		$this->commands->dispatch(new SetProjectLogoCommand($project->toString(), self::png(20, 20, [30, 30, 200])));
		$second = $this->logo();
		self::assertNotSame($first, $second);
		$both = ['barney/project-logos/'.$first, 'barney/project-logos/'.$second];
		sort($both);
		self::assertSame($both, $this->store->keys(), 'The previous logo stays: a backup made while it was shown points at it');

		$this->commands->dispatch(new RemoveProjectLogoCommand($project->toString()));
		self::assertNull($this->logo());
		self::assertSame($both, $this->store->keys(), 'Removing the logo keeps its file, for the same reason');
	}

	public function testAHostsPictureIsKeptInItsOwnFolderAndTheOnesBeforeStay(): void
	{
		$this->connect();
		$this->commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$image = fn (): ?string => $this->queries->ask(new FindHostQuery('sarge'), HostView::class)->image;

		$this->commands->dispatch(new SetHostImageCommand('sarge', self::png(40, 30, [30, 160, 30])));
		$first = $image();
		self::assertNotNull($first);
		$stored = $this->store->objects['barney/host-images/'.$first] ?? null;
		self::assertNotNull($stored, 'The picture is in the hosts\' folder, under the prefix');
		$size = getimagesizefromstring($stored['body']);
		self::assertIsArray($size);
		self::assertSame([512, 512, \IMAGETYPE_WEBP], [$size[0], $size[1], $size[2]], 'Drawn again square, as WebP');

		$this->commands->dispatch(new SetHostImageCommand('sarge', self::png(20, 20, [160, 30, 30])));
		$this->commands->dispatch(new RemoveHostImageCommand('sarge'));
		self::assertNull($image());
		self::assertCount(2, $this->store->keys(), 'Both pictures stay, for the backups that point at them');
	}

	public function testWhatIsNotAPictureIsRefused(): void
	{
		$this->connect();
		$project = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $project);

		$this->expectException(\InvalidArgumentException::class);
		$this->commands->dispatch(new SetProjectLogoCommand($project->toString(), '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'));
	}

	public function testWithoutABucketALogoIsRefused(): void
	{
		$project = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $project);

		$this->expectException(StorageNotConnected::class);
		$this->commands->dispatch(new SetProjectLogoCommand($project->toString(), self::png(10, 10, [0, 0, 0])));
	}

	public function testEachServiceIsReachedAtItsOwnAddressFromWhatItsFormAsks(): void
	{
		$account = str_repeat('0a', 16);
		$this->commands->dispatch(new ConnectStorageCommand('cloudflare-r2', 'https://ignored.example.com', 'ignored', strtoupper($account), 'barney', 'r2-key', 'not-a-real-secret-but-long', false, ''));
		$r2 = $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class);
		self::assertSame(['cloudflare-r2', 'https://'.$account.'.r2.cloudflarestorage.com', 'auto', true, $account], [$r2->service, $r2->endpoint, $r2->region, $r2->pathStyle, $r2->account], 'R2: the account names the host, the region is "auto", the form gets the account back');

		$this->commands->dispatch(new ConnectStorageCommand('backblaze-b2', null, 'us-west-004', '', 'barney', 'b2-key', 'another-secret-but-long', false, ''));
		$b2 = $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class);
		self::assertSame(['https://s3.us-west-004.backblazeb2.com', 'us-west-004', null], [$b2->endpoint, $b2->region, $b2->account]);

		$this->commands->dispatch(new ConnectStorageCommand('amazon-s3', 'https://ignored.example.com', 'eu-west-3', '', 'barney', 'aws-key', 'yet-another-secret-long', true, ''));
		$s3 = $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class);
		self::assertSame([null, 'eu-west-3', false], [$s3->endpoint, $s3->region, $s3->pathStyle], 'Amazon S3: AWS\'s own address, virtual-hosted');
	}

	public function testAnotherServiceNeedsItsOwnSecret(): void
	{
		$this->connect();
		$this->commands->dispatch(new ConnectStorageCommand('other', 'http://storage:9000', 'us-east-1', '', 'renamed', 'barney-dev', '', true, 'barney'));
		self::assertSame('renamed', $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class)->bucket, 'The same service keeps the stored secret');

		$this->expectException(\InvalidArgumentException::class);
		$this->commands->dispatch(new ConnectStorageCommand('cloudflare-r2', null, '', str_repeat('0a', 16), 'barney', 'r2-key', '', false, ''));
	}

	public function testAMalformedAccountOrRegionIsRefusedBeforeTheBucketIsTried(): void
	{
		foreach ([['cloudflare-r2', '', 'not-an-account'], ['backblaze-b2', 'us-west', ''], ['other', '', '']] as [$service, $region, $account]) {
			try {
				$this->commands->dispatch(new ConnectStorageCommand($service, null, $region, $account, 'barney', 'key', 'not-a-real-secret-but-long', true, ''));
				self::fail($service.' took a malformed address');
			} catch (\InvalidArgumentException) {
			}
		}
		self::assertSame([], $this->store->keys(), 'Nothing was written');
	}

	private function connect(): void
	{
		$this->commands->dispatch(new ConnectStorageCommand('other', 'http://storage:9000', 'us-east-1', '', 'barney', 'barney-dev', 'not-a-real-secret-but-long', true, 'barney'));
	}

	private function logo(): ?string
	{
		return $this->queries->ask(new FindProjectByKeyQuery('litmind'), ProjectView::class)->logo;
	}

	/**
	 * @param array{int<0, 255>, int<0, 255>, int<0, 255>} $rgb
	 */
	public static function png(int $width, int $height, array $rgb): string
	{
		$image = imagecreatetruecolor(max(1, $width), max(1, $height));
		imagefill($image, 0, 0, (int) imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
		ob_start();
		imagepng($image);

		return (string) ob_get_clean();
	}
}
