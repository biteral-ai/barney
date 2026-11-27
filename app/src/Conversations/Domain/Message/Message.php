<?php

declare(strict_types=1);

namespace App\Conversations\Domain\Message;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Conversations, Domain: the aggregate for one message of an item's conversation: what a person
 * wrote, or what Lenny's agent answered (or why it could not).
 *
 * Invariants:
 * - a message belongs to one project and one item, and never changes once written;
 * - it has a text, at most 50 000 characters;
 * - an agent's message names the turn that produced it.
 */
class Message
{
	private string $author;

	private function __construct(
		private MessageId $id,
		private ProjectId $projectId,
		private string $itemId,
		Author $author,
		private string $authorName,
		private string $body,
		private ?string $turnId,
		private bool $failure,
		private \DateTimeImmutable $createdAt,
	) {
		$this->author = $author->value;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function fromPerson(MessageId $id, ProjectId $projectId, string $itemId, string $name, string $body, \DateTimeImmutable $now): self
	{
		return new self($id, $projectId, $itemId, Author::Person, $name, self::text($body), null, false, $now);
	}

	public static function fromLenny(MessageId $id, ProjectId $projectId, string $itemId, string $turnId, string $body, bool $failure, \DateTimeImmutable $now): self
	{
		$body = trim($body);

		return new self($id, $projectId, $itemId, Author::Lenny, 'Lenny', '' === $body ? '(no answer)' : mb_substr($body, 0, 50000), $turnId, $failure, $now);
	}

	public function id(): MessageId
	{
		return $this->id;
	}

	public function projectId(): ProjectId
	{
		return $this->projectId;
	}

	public function itemId(): string
	{
		return $this->itemId;
	}

	public function author(): Author
	{
		return Author::from($this->author);
	}

	public function authorName(): string
	{
		return $this->authorName;
	}

	public function body(): string
	{
		return $this->body;
	}

	public function turnId(): ?string
	{
		return $this->turnId;
	}

	public function isFailure(): bool
	{
		return $this->failure;
	}

	public function createdAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}

	private static function text(string $body): string
	{
		$body = trim($body);
		if ('' === $body || mb_strlen($body) > 50000) {
			throw new \InvalidArgumentException('A message needs a text of at most 50 000 characters.');
		}

		return $body;
	}
}
