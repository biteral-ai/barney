<?php

declare(strict_types=1);

namespace App\Conversations\Domain\Message;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Conversations, Domain port: where messages are kept.
 */
interface MessageRepository
{
	public function add(Message $message): void;

	/**
	 * One item's conversation, oldest first, within its project only.
	 *
	 * @return list<Message>
	 */
	public function ofItem(ProjectId $projectId, string $itemId): array;
}
