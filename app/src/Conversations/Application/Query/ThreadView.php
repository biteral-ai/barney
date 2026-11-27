<?php

declare(strict_types=1);

namespace App\Conversations\Application\Query;

/**
 * Conversations, Application read model: an item's conversation, oldest first.
 */
final readonly class ThreadView
{
	/**
	 * @param list<MessageView> $messages
	 */
	public function __construct(public array $messages)
	{
	}
}
