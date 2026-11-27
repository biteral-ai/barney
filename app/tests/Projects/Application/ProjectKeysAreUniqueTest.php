<?php

declare(strict_types=1);

namespace App\Tests\Projects\Application;

use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Domain\Project\DuplicateProjectKey;
use App\Shared\Application\Bus\CommandBus;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects that a project key names exactly one project: the command line opens items by key,
 * so two projects sharing one would send work to the wrong project.
 */
final class ProjectKeysAreUniqueTest extends KernelTestCase
{
	use FreshDatabase;

	public function testASecondProjectWithTheSameKeyIsRefused(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$commands = $container->get(CommandBus::class);
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));

		$this->expectException(DuplicateProjectKey::class);
		$commands->dispatch(new AddProjectCommand('litmind', 'Another Litmind'));
	}
}
