<?php

declare(strict_types=1);

namespace App\Runs\Application\Event;

use App\Shared\Application\Bus\DomainEvent;

/**
 * Runs, Application event: a turn ended, with the agent's reply or the reason it failed. The
 * Conversations context answers it: it adds the reply to the item's conversation and gives the
 * item back to the owner.
 */
final readonly class TurnEnded implements DomainEvent
{
	public function __construct(
		public string $turnId,
		public string $projectId,
		public string $itemId,
		public bool $failed,
		public string $text,
		public int $tokens,
	) {
	}
}
