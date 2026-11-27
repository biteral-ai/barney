<?php

declare(strict_types=1);

namespace App\Items\Application\Query;

use App\Items\Domain\Item\Item;

/**
 * Items, Application read model: one item as the Inbox and the item screen show it.
 *
 * Phase, turn and source are their enum values (`building`, `owner`, `sentry`); the interface
 * turns them into words through its translations.
 */
final readonly class ItemView
{
	public function __construct(
		public string $id,
		public string $title,
		public string $source,
		public string $phase,
		public string $turn,
		public \DateTimeImmutable $openedAt,
		public \DateTimeImmutable $waitingSince,
	) {
	}

	public static function of(Item $item): self
	{
		return new self(
			$item->id()->toString(),
			$item->title(),
			$item->source()->value,
			$item->phase()->value,
			$item->turn()->value,
			$item->openedAt(),
			$item->waitingSince(),
		);
	}
}
