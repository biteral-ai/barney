<?php

declare(strict_types=1);

namespace App\Tests\Instructions\Application;

use App\Instructions\Application\Command\WriteInstructionCommand;
use App\Instructions\Application\Query\InstructionSetQuery;
use App\Instructions\Application\Query\InstructionSetView;
use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects what a project's turns are told: the global guidance and then the project's own,
 * never another project's; a project's skill replaces a global one of the same name; a skill
 * needs a description.
 */
final class InstructionSetTest extends KernelTestCase
{
	use FreshDatabase;

	private CommandBus $commands;

	protected function setUp(): void
	{
		self::bootKernel();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		$this->commands = self::getContainer()->get(CommandBus::class);
		$this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$this->commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
	}

	public function testATurnGetsTheGlobalsThenItsOwnAndNeverAnotherProjects(): void
	{
		$this->commands->dispatch(new WriteInstructionCommand('global', 'rule', 'no-production', 'Never touch production.'));
		$this->commands->dispatch(new WriteInstructionCommand('litmind', 'guide', 'house-style', 'Tabs, four wide.'));
		$this->commands->dispatch(new WriteInstructionCommand('wheeeels', 'guide', 'house-style', 'Spaces, two wide.'));

		$set = $this->set('litmind');

		self::assertStringContainsString('Never touch production.', $set->guidance);
		self::assertStringContainsString('Tabs, four wide.', $set->guidance);
		self::assertStringNotContainsString('Spaces, two wide.', $set->guidance);
		self::assertLessThan(strpos($set->guidance, 'Tabs, four wide.'), strpos($set->guidance, 'Never touch production.'), 'The globals come first');
	}

	public function testAProjectsSkillReplacesAGlobalOneOfTheSameName(): void
	{
		$this->commands->dispatch(new WriteInstructionCommand('global', 'skill', 'deploy', 'Run make deploy.', 'How to deploy'));
		$this->commands->dispatch(new WriteInstructionCommand('litmind', 'skill', 'deploy', 'Run make deploy COMMIT=sha.', 'How to deploy Litmind'));

		$skills = $this->set('litmind')->skills;

		self::assertCount(1, $skills);
		self::assertSame('Run make deploy COMMIT=sha.', $skills[0]->body);
		self::assertCount(1, $this->set('wheeeels')->skills);
		self::assertSame('Run make deploy.', $this->set('wheeeels')->skills[0]->body);
	}

	public function testASkillNeedsADescription(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->commands->dispatch(new WriteInstructionCommand('global', 'skill', 'deploy', 'Run make deploy.'));
	}

	private function set(string $project): InstructionSetView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new InstructionSetQuery($project), InstructionSetView::class);
	}
}
