<?php

declare(strict_types=1);

namespace App\Conversations\Application\Event;

use App\Conversations\Domain\Message\Message;
use App\Conversations\Domain\Message\MessageId;
use App\Conversations\Domain\Message\MessageRepository;
use App\Items\Application\Command\PassTurnCommand;
use App\Runs\Application\Event\TurnEnded;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Conversations, Application: when a turn ends, its reply (or why it failed) joins the item's
 * conversation and the item waits for its owner again.
 */
#[AsEventHandler]
final readonly class TurnEndedHandler
{
	public function __construct(
		private MessageRepository $messages,
		private CommandBus $commands,
		private Clock $clock,
	) {
	}

	public function __invoke(TurnEnded $event): void
	{
		$text = $event->failed ? 'The turn failed: '.$event->text : $event->text;
		$this->messages->add(Message::fromLenny(MessageId::generate(), ProjectId::fromString($event->projectId), $event->itemId, $event->turnId, $text, $event->failed, $this->clock->now()));
		$this->commands->dispatch(new PassTurnCommand($event->projectId, $event->itemId, 'owner'));
	}
}
