<?php

declare(strict_types=1);

namespace App\Items\Application\Command;

use App\Items\Domain\Item\Item;
use App\Items\Domain\Item\ItemId;
use App\Items\Domain\Item\ItemRepository;
use App\Items\Domain\Item\Source;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Items, Application: handles OpenItemCommand.
 *
 * Does not check that the project exists: the caller resolved it through the Projects context
 * (its CurrentProject port or its FindProjectByKey query) before sending the command.
 */
#[AsCommandHandler]
final readonly class OpenItemHandler
{
	public function __construct(
		private ItemRepository $items,
		private Clock $clock,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the title, the project id or the source is not valid
	 * @throws \ValueError               when the source is unknown
	 */
	public function __invoke(OpenItemCommand $command): ItemId
	{
		$item = Item::open(
			ItemId::generate(),
			ProjectId::fromString($command->projectId),
			$command->title,
			Source::from($command->source),
			$this->clock->now(),
		);
		$this->items->save($item);

		return $item->id();
	}
}
