<?php

declare(strict_types=1);

namespace App\Tests\Runs\Application;

use App\Runs\Application\Command\ExpireStaleTurns;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects that no job waits for ever on a turn whose work was lost (a worker killed, a database
 * restored under it): a turn open well past the longest it may take fails, saying why, and a turn
 * still within its time is left alone.
 */
final class ExpiringStaleTurnsTest extends KernelTestCase
{
	use FreshDatabase;

	public function testATurnOpenLongPastItsTimeFails(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$turns = $container->get(TurnRepository::class);
		$lost = Turn::queue(TurnId::generate(), ProjectId::generate(), 'litmind', 'job-1', 'claude', 'Why?', null, new \DateTimeImmutable('-3 hours'));
		$lost->start(new \DateTimeImmutable('-3 hours'));
		$turns->add($lost);
		$running = Turn::queue(TurnId::generate(), ProjectId::generate(), 'litmind', 'job-2', 'claude', 'Why?', null, new \DateTimeImmutable('-2 minutes'));
		$running->start(new \DateTimeImmutable('-2 minutes'));
		$turns->add($running);
		$container->get(EntityManagerInterface::class)->flush();

		$expired = $container->get(CommandBus::class)->dispatch(new ExpireStaleTurns());

		self::assertSame(1, $expired);
		self::assertSame(TurnStatus::Failed, $turns->find($lost->id())?->status());
		self::assertStringContainsString('Nothing followed this turn', (string) $turns->find($lost->id())?->failure());
		self::assertSame(TurnStatus::Running, $turns->find($running->id())?->status(), 'A turn within its time keeps running');
	}
}
