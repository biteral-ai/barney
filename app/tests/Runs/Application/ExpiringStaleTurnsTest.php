<?php

declare(strict_types=1);

namespace App\Tests\Runs\Application;

use App\Conversations\Domain\Message\MessageRepository;
use App\Jobs\Application\Command\OpenJobCommand;
use App\Jobs\Application\Command\PassTurnCommand;
use App\Jobs\Application\Query\JobView;
use App\Jobs\Application\Query\ShowJobQuery;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Runs\Application\Command\ExpireStaleTurns;
use App\Runs\Application\Command\RunTurnWork;
use App\Runs\Application\Command\RunTurnWorkHandler;
use App\Runs\Application\Event\TurnEnded;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\EventBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects that no job waits for ever on a turn whose work was lost (a worker killed, a database
 * restored under it): a turn open well past the longest it may take fails, saying why in its
 * conversation, and its job goes back to the owner; a turn still within its time is left alone. A
 * turn that ended without its conversation being told (its worker went away in between) is told
 * when its work is given again, once.
 */
final class ExpiringStaleTurnsTest extends KernelTestCase
{
	use FreshDatabase;

	private ProjectId $project;

	private string $job;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$commands = $container->get(CommandBus::class);
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$this->project = ProjectId::fromString($container->get(QueryBus::class)->ask(new FindProjectByKeyQuery('litmind'), ProjectView::class)->id);
		$job = $commands->dispatch(new OpenJobCommand($this->project->toString(), 'Why does the feed fail?', 'backlog'));
		self::assertInstanceOf(\Stringable::class, $job);
		$this->job = (string) $job;
		$commands->dispatch(new PassTurnCommand($this->project->toString(), $this->job, 'barney'));
	}

	public function testATurnOpenLongPastItsTimeFailsAndItsConversationIsTold(): void
	{
		$container = self::getContainer();
		$turns = $container->get(TurnRepository::class);
		$lost = Turn::queue(TurnId::generate(), $this->project, 'litmind', $this->job, 'claude', 'Why?', null, new \DateTimeImmutable('-3 hours'));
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

		$messages = $container->get(MessageRepository::class)->ofJob($this->project, $this->job);
		self::assertCount(1, $messages, 'The conversation is told: it must not stay silent after the person\'s message');
		self::assertStringContainsString('Nothing followed this turn', $messages[0]->body());
		self::assertSame('owner', $container->get(QueryBus::class)->ask(new ShowJobQuery($this->project->toString(), $this->job), JobView::class)->turn, 'The job goes back to the owner');
	}

	public function testATurnThatEndedUntoldIsToldWhenItsWorkIsGivenAgainAndOnlyOnce(): void
	{
		$container = self::getContainer();
		$turns = $container->get(TurnRepository::class);
		// Its worker saved the turn's end and went away before telling anyone.
		$turn = Turn::queue(TurnId::generate(), $this->project, 'litmind', $this->job, 'claude', 'Why?', null, new \DateTimeImmutable('-5 minutes'));
		$turn->start(new \DateTimeImmutable('-5 minutes'));
		$turn->finish('Because the author has no city.', null, [], new \DateTimeImmutable('-1 minute'));
		$turns->add($turn);
		$container->get(EntityManagerInterface::class)->flush();
		self::assertTrue($turn->awaitsAnnouncing());

		$handler = $container->get(RunTurnWorkHandler::class);
		$handler(new RunTurnWork($turn->id()->toString(), null));
		$handler(new RunTurnWork($turn->id()->toString(), null));

		$messages = $container->get(MessageRepository::class)->ofJob($this->project, $this->job);
		self::assertCount(1, $messages, 'Told once, however many times its work comes back');
		// Told again by an event that went out twice (its worker went away before marking it told).
		$container->get(EventBus::class)->publish(new TurnEnded($turn->id()->toString(), $this->project->toString(), $this->job, false, 'Because the author has no city.', 0));
		self::assertCount(1, $container->get(MessageRepository::class)->ofJob($this->project, $this->job), 'The same turn told twice is one message');
		self::assertSame('Because the author has no city.', $messages[0]->body());
		self::assertFalse($turn->awaitsAnnouncing());
		self::assertSame('owner', $container->get(QueryBus::class)->ask(new ShowJobQuery($this->project->toString(), $this->job), JobView::class)->turn);
	}
}
