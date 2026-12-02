<?php

declare(strict_types=1);

namespace App\Tests\Hosts\Presentation;

use App\Hosts\Application\Command\AddHostCommand;
use App\Hosts\Application\Command\CheckHostWork;
use App\Hosts\Application\Command\CheckHostWorkHandler;
use App\Hosts\Application\Command\QueueHostCheckCommand;
use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\WorkHosts;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostView;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects a host's check from the page: it is queued, so no page waits on the host, and it always
 * ends with a result, the check breaking included, so the page following it never waits forever.
 */
final class CheckingAHostTest extends KernelTestCase
{
	use FreshDatabase;

	private ?\Throwable $breaks = null;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$container->set(WorkHosts::class, new readonly class($this) implements WorkHosts {
			public function __construct(private CheckingAHostTest $test)
			{
			}

			public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null, array $environment = [], ?callable $goesOn = null): DockerResult
			{
				return $this->test->answer();
			}
		});
		$container->get(CommandBus::class)->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
	}

	public function answer(): DockerResult
	{
		if (null !== $this->breaks) {
			throw $this->breaks;
		}

		return new DockerResult(0, '29.1|Debian GNU/Linux 13|runc sysbox-runc ', '');
	}

	public function testACheckEndsWithItsResult(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new QueueHostCheckCommand('sarge'));

		$host = $this->host();
		self::assertNull($host->checkingSince);
		self::assertTrue($host->lastCheckOk);
	}

	public function testACheckThatBreaksStillEnds(): void
	{
		$this->breaks = new \LogicException('The SSH client is missing.');
		$hosts = self::getContainer()->get(HostRepository::class);
		$queued = $hosts->findByKey(HostKey::fromString('sarge'));
		self::assertNotNull($queued);
		$queued->checkQueued(new \DateTimeImmutable());
		$hosts->save($queued);
		// As the quick worker does it (in tests queued work runs inside the command's transaction,
		// which the failure would undo): the failure is thrown on, for the `failed` transport.
		try {
			self::getContainer()->get(CheckHostWorkHandler::class)(new CheckHostWork('sarge'));
			self::fail('The failure is thrown on');
		} catch (\LogicException) {
		}

		$host = $this->host();
		self::assertNull($host->checkingSince, 'Never left checking');
		self::assertFalse($host->lastCheckOk);
		self::assertStringContainsString('The SSH client is missing.', (string) $host->lastCheckReport);
	}

	private function host(): HostView
	{
		self::getContainer()->get(EntityManagerInterface::class)->clear();

		return self::getContainer()->get(QueryBus::class)->ask(new FindHostQuery('sarge'), HostView::class);
	}
}
