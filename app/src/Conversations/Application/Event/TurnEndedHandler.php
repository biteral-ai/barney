<?php

declare(strict_types=1);

namespace App\Conversations\Application\Event;

use App\Conversations\Domain\Message\Message;
use App\Conversations\Domain\Message\MessageId;
use App\Conversations\Domain\Message\MessageRepository;
use App\Jobs\Application\Command\PassTurnCommand;
use App\Runs\Application\Event\TurnEnded;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Conversations, Application: when a turn ends, its reply (or why it failed) joins the job's
 * conversation and the job waits for its owner again.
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
		// A turn's end may be told twice (its worker went away before marking it told): one message.
		if (!$this->messages->hasOfTurn(ProjectId::fromString($event->projectId), $event->turnId)) {
			$this->messages->add(Message::fromBarney(MessageId::generate(), ProjectId::fromString($event->projectId), $event->jobId, $event->turnId, $text, $event->failed, $this->clock->now()));
		}
		try {
			$this->commands->dispatch(new PassTurnCommand($event->projectId, $event->jobId, 'owner'));
		} catch (NotFound) {
			// Its job was deleted meanwhile: there is nobody to give it back to.
		}
	}
}
