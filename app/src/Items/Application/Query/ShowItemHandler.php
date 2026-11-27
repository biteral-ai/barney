<?php

declare(strict_types=1);

namespace App\Items\Application\Query;

use App\Items\Domain\Item\ItemId;
use App\Items\Domain\Item\ItemRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Items, Application: handles ShowItemQuery.
 */
#[AsQueryHandler]
final readonly class ShowItemHandler
{
	public function __construct(private ItemRepository $items)
	{
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(ShowItemQuery $query): ItemView
	{
		try {
			$itemId = ItemId::fromString($query->itemId);
		} catch (\InvalidArgumentException) {
			throw new NotFound('No such item.');
		}

		return ItemView::of($this->items->get($itemId, ProjectId::fromString($query->projectId)));
	}
}
