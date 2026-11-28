<?php

declare(strict_types=1);

namespace App\Tests\Hosts\Infrastructure;

use App\Hosts\Application\Command\AddHostCommand;
use App\Hosts\Application\Command\HostNotReady;
use App\Hosts\Application\Port\WorkHosts;
use App\Hosts\Domain\Host\HostId;
use App\Shared\Application\Bus\CommandBus;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects the rule that Barney connects to a work host only after the owner trusted its own SSH
 * key: before that, no SSH connection is even attempted.
 */
final class UntrustedHostsAreNeverContactedTest extends KernelTestCase
{
	use FreshDatabase;

	public function testAHostWhoseKeyWasNeverTrustedIsRefused(): void
	{
		self::bootKernel();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		$id = self::getContainer()->get(CommandBus::class)->dispatch(new AddHostCommand('elsewhere', 'Elsewhere', '192.0.2.1'));
		self::assertInstanceOf(HostId::class, $id);

		$this->expectException(HostNotReady::class);
		self::getContainer()->get(WorkHosts::class)->docker($id->toString(), ['ps']);
	}
}
