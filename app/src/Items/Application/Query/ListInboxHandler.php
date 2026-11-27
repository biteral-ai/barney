<?php

declare(strict_types=1);

namespace App\Items\Application\Query;

use App\Items\Domain\Item\ItemRepository;
use App\Items\Domain\Item\Phase;
use App\Items\Domain\Item\Turn;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Items, Application: handles ListInboxQuery, sorting the project's unshipped items into the
 * Inbox's groups by whose turn it is.
 */
#[AsQueryHandler]
final readonly class ListInboxHandler
{
	public function __construct(private ItemRepository $items)
	{
	}

	public function __invoke(ListInboxQuery $query): InboxView
	{
		$groups = ['needsYou' => [], 'lennyWorking' => [], 'waiting' => [], 'parked' => []];
		foreach ($this->items->unshippedIn(ProjectId::fromString($query->projectId)) as $item) {
			$group = match (true) {
				Phase::Parked === $item->phase() => 'parked',
				Turn::Owner === $item->turn() => 'needsYou',
				Turn::Lenny === $item->turn() => 'lennyWorking',
				default => 'waiting',
			};
			$groups[$group][] = ItemView::of($item);
		}

		return new InboxView($groups['needsYou'], $groups['lennyWorking'], $groups['waiting'], $groups['parked']);
	}
}
