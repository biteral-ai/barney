<?php

declare(strict_types=1);

namespace App\Conversations\Application\Query;

use App\Conversations\Domain\Message\Message;
use App\Conversations\Domain\Message\MessageRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Conversations, Application: handles ThreadQuery.
 */
#[AsQueryHandler]
final readonly class ThreadHandler
{
	public function __construct(private MessageRepository $messages)
	{
	}

	public function __invoke(ThreadQuery $query): ThreadView
	{
		return new ThreadView(array_map(
			static fn (Message $message): MessageView => new MessageView($message->author()->value, $message->authorName(), $message->body(), $message->turnId(), $message->isFailure(), $message->createdAt()),
			$this->messages->ofItem(ProjectId::fromString($query->projectId), $query->itemId),
		));
	}
}
