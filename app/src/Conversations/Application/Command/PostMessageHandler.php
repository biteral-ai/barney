<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Conversations\Domain\Message\Message;
use App\Conversations\Domain\Message\MessageId;
use App\Conversations\Domain\Message\MessageRepository;
use App\Items\Application\Command\PassTurnCommand;
use App\Items\Application\Query\ItemView;
use App\Items\Application\Query\ShowItemQuery;
use App\Runs\Application\Command\StartTurnCommand;
use App\Runs\Application\Query\ItemTurnsQuery;
use App\Runs\Application\Query\ItemTurnsView;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Conversations, Application: handles PostMessageCommand.
 *
 * The item must be the project's (Items answers NotFound otherwise) and the agent must not be
 * answering already: one turn at a time per item. If the turn cannot even be queued (the project
 * has no environment or provider yet), the reason is written in the conversation and the item
 * stays with the person.
 */
#[AsCommandHandler]
final readonly class PostMessageHandler
{
	public function __construct(
		private MessageRepository $messages,
		private QueryBus $queries,
		private CommandBus $commands,
		private Clock $clock,
	) {
	}

	/**
	 * @throws NotFound
	 * @throws AgentBusy
	 * @throws \InvalidArgumentException
	 */
	public function __invoke(PostMessageCommand $command): void
	{
		$item = $this->queries->ask(new ShowItemQuery($command->projectId, $command->itemId), ItemView::class);
		if (null !== $this->queries->ask(new ItemTurnsQuery($command->projectId, $command->itemId), ItemTurnsView::class)->open()) {
			throw AgentBusy::create();
		}
		$projectId = ProjectId::fromString($command->projectId);
		$this->messages->add(Message::fromPerson(MessageId::generate(), $projectId, $item->id, $command->authorName, $command->body, $this->clock->now()));

		// The item passes to Lenny before the turn is queued: the turn may end (and give it back)
		// before this handler returns.
		$this->commands->dispatch(new PassTurnCommand($command->projectId, $item->id, 'lenny'));
		try {
			$this->commands->dispatch(new StartTurnCommand($command->projectId, $command->projectKey, $item->id, $item->title, $command->body));
		} catch (DomainException $cannot) {
			$this->messages->add(Message::fromLenny(MessageId::generate(), $projectId, $item->id, 'none', 'I cannot answer yet: '.$cannot->getMessage(), true, $this->clock->now()));
			$this->commands->dispatch(new PassTurnCommand($command->projectId, $item->id, 'owner'));
		}
	}
}
