<?php

declare(strict_types=1);

namespace App\Tests\Environments\Application;

use App\Environments\Application\Command\HostRoutes;
use App\Environments\Application\Command\RemoveContainerWork;
use App\Environments\Application\Command\RemoveContainerWorkHandler;
use App\Environments\Application\Port\ContainerFailure;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\RecordedWork;
use App\Tests\Support\StandInContainers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects that a removed project's container does not stay on its host because the host did not
 * answer for a moment: a removal that fails is queued again, later each time, and after its last
 * try it is kept as failed for someone to see, never dropped.
 */
final class RemovingAContainerTest extends KernelTestCase
{
	use FreshDatabase;

	public function testARemovalThatFailsIsTriedAgainLaterThenKeptAsFailed(): void
	{
		self::bootKernel();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		$containers = new StandInContainers();
		$containers->failure = 'Could not remove the container barney-litmind: the host did not answer';
		$work = new RecordedWork();
		$handler = new RemoveContainerWorkHandler($containers, self::getContainer()->get(HostRoutes::class), $work);

		$handler(new RemoveContainerWork('host-1', 'litmind', 'barney-litmind', 'barney-project-litmind', ['barney-litmind-work']));

		$again = $work->queued[0]['work'] ?? null;
		self::assertInstanceOf(RemoveContainerWork::class, $again);
		self::assertSame(2, $again->attempt);
		self::assertSame(60, $work->queued[0]['delay']);

		$handler(new RemoveContainerWork('host-1', 'litmind', 'barney-litmind', 'barney-project-litmind', ['barney-litmind-work'], 3));
		self::assertSame(240, $work->queued[1]['delay'], 'Later each time');

		$this->expectException(ContainerFailure::class);
		$handler(new RemoveContainerWork('host-1', 'litmind', 'barney-litmind', 'barney-project-litmind', ['barney-litmind-work'], RemoveContainerWorkHandler::ATTEMPTS));
	}
}
