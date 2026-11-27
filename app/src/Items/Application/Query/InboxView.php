<?php

declare(strict_types=1);

namespace App\Items\Application\Query;

/**
 * Items, Application read model: one project's Inbox, in the groups the list shows.
 *
 * Shipped items are not in it. Each group is ordered by how long its items have waited, longest
 * first.
 */
final readonly class InboxView
{
	/**
	 * @param list<ItemView> $needsYou     waiting for the owner
	 * @param list<ItemView> $lennyWorking being worked on
	 * @param list<ItemView> $waiting      waiting on something outside
	 * @param list<ItemView> $parked       stopped for good until the owner brings them back
	 */
	public function __construct(
		public array $needsYou,
		public array $lennyWorking,
		public array $waiting,
		public array $parked,
	) {
	}

	public function isEmpty(): bool
	{
		return [] === $this->needsYou && [] === $this->lennyWorking && [] === $this->waiting && [] === $this->parked;
	}
}
