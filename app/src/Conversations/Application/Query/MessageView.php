<?php

declare(strict_types=1);

namespace App\Conversations\Application\Query;

/**
 * Conversations, Application read model: one message of a conversation.
 */
final readonly class MessageView
{
	public function __construct(
		public string $author,
		public string $authorName,
		public string $body,
		public ?string $turnId,
		public bool $failure,
		public \DateTimeImmutable $createdAt,
	) {
	}
}
