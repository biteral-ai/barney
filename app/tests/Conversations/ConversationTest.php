<?php

declare(strict_types=1);

namespace App\Tests\Conversations;

use App\Conversations\Application\Command\AgentBusy;
use App\Conversations\Application\Command\PostMessageCommand;
use App\Conversations\Application\Query\ThreadQuery;
use App\Conversations\Application\Query\ThreadView;
use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Items\Application\Command\OpenItemCommand;
use App\Items\Application\Query\ItemView;
use App\Items\Application\Query\ShowItemQuery;
use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Application\Command\ConfigureProviderCommand;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Application\Query\ItemTurnsQuery;
use App\Runs\Application\Query\ItemTurnsView;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Environments\Application\StandInContainers;
use App\Tests\Runs\Application\StandInRunner;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects an item's conversation, with the container replaced by a stand-in (and the worker's
 * work done at once, as in every test): the person's message starts a turn and the reply joins
 * the conversation, with its tokens kept and the item back with the owner; a conversation stays in
 * its project; one turn at a time per item; a turn that cannot start says why, in the conversation.
 */
final class ConversationTest extends KernelTestCase
{
	use FreshDatabase;

	private CommandBus $commands;

	private QueryBus $queries;

	private StandInRunner $runner;

	private string $litmind;

	private string $item;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$this->runner = new StandInRunner();
		$container->set(TurnRunner::class, $this->runner);
		$container->set(ProjectContainers::class, new StandInContainers());
		$manifest = new MockResponse((string) json_encode(['platforms' => ['linux-x64' => ['checksum' => str_repeat('a', 64)]]]));
		$container->set(AgentPrograms::class, new class(new ClaudeCodeProgram(new MockHttpClient($manifest))) implements AgentPrograms {
			public function __construct(private ClaudeCodeProgram $program)
			{
			}

			public function for(ProviderKind $kind): AgentProgram
			{
				return $this->program;
			}
		});
		$this->commands = $container->get(CommandBus::class);
		$this->queries = $container->get(QueryBus::class);

		$this->commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$this->commands->dispatch(new ConfigureProviderCommand('claude', 'claude-code', '2.1.289'));
		$this->commands->dispatch(new SetProviderCredentialCommand('claude', 'subscription-token', 'sk-ant-oat01-thisisnotarealtokenbutlongenough'));
		$litmind = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $litmind);
		$this->litmind = $litmind->toString();
		$this->commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		$this->commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$this->commands->dispatch(new CloneRepositoryCommand('litmind'));
		$item = $this->commands->dispatch(new OpenItemCommand($this->litmind, 'Scene feed fails for authors without a city', 'sentry'));
		self::assertInstanceOf(\Stringable::class, $item);
		$this->item = (string) $item;
	}

	public function testAMessageGetsLennysReplyAndTheItemComesBack(): void
	{
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->item, 'Ada', 'Why does the feed fail?'));

		$messages = $this->thread()->messages;
		self::assertCount(2, $messages);
		self::assertSame(['person', 'lenny'], [$messages[0]->author, $messages[1]->author]);
		self::assertSame('Because.', $messages[1]->body);
		self::assertSame('owner', $this->queries->ask(new ShowItemQuery($this->litmind, $this->item), ItemView::class)->turn);

		$turns = $this->queries->ask(new ItemTurnsQuery($this->litmind, $this->item), ItemTurnsView::class);
		self::assertSame(100, $turns->totalTokens, 'The turn\'s tokens are in the ledger');
		self::assertSame(['Read README.md'], $turns->turns[0]->progress);
		self::assertNotEmpty($this->runner->cleaned, 'The turn\'s folder is removed');
		self::assertStringContainsString('Scene feed fails for authors without a city', $this->runner->files?->files['instructions.md'] ?? '', 'The agent is told which item it works on');
	}

	public function testTheNextMessageResumesTheConversation(): void
	{
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->item, 'Ada', 'Why does the feed fail?'));
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->item, 'Ada', 'And how do we fix it?'));

		self::assertNotNull($this->runner->turn);
		$command = $this->runner->turn->command;
		$at = array_search('--resume', $command, true);
		self::assertIsInt($at, 'The second turn resumes the first one\'s session');
		self::assertSame('s-1', $command[$at + 1]);
	}

	public function testAConversationStaysInItsProject(): void
	{
		$other = $this->commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::assertInstanceOf(ProjectId::class, $other);

		$this->expectException(NotFound::class);
		$this->commands->dispatch(new PostMessageCommand($other->toString(), 'wheeeels', $this->item, 'Ada', 'Hello from another project'));
	}

	public function testOneTurnAtATimePerItem(): void
	{
		// A turn still waiting for the worker.
		self::getContainer()->get(TurnRepository::class)->add(Turn::queue(TurnId::generate(), ProjectId::fromString($this->litmind), 'litmind', $this->item, 'claude', 'First', null, new \DateTimeImmutable()));

		$this->expectException(AgentBusy::class);
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->item, 'Ada', 'Second'));
	}

	public function testATurnThatCannotStartSaysWhy(): void
	{
		$wheeeels = $this->commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::assertInstanceOf(ProjectId::class, $wheeeels);
		$opened = $this->commands->dispatch(new OpenItemCommand($wheeeels->toString(), 'Route export drops the last point', 'backlog'));
		self::assertInstanceOf(\Stringable::class, $opened);
		$item = (string) $opened;

		$this->commands->dispatch(new PostMessageCommand($wheeeels->toString(), 'wheeeels', $item, 'Ada', 'Why?'));

		$messages = $this->queries->ask(new ThreadQuery($wheeeels->toString(), $item), ThreadView::class)->messages;
		self::assertCount(2, $messages);
		self::assertTrue($messages[1]->failure);
		self::assertStringContainsString('no environment', $messages[1]->body);
	}

	private function thread(): ThreadView
	{
		return $this->queries->ask(new ThreadQuery($this->litmind, $this->item), ThreadView::class);
	}
}
