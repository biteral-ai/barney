<?php

declare(strict_types=1);

namespace App\Items\Application\Command;

use App\Items\Domain\Item\IllegalMove;
use App\Items\Domain\Item\ItemId;
use App\Items\Domain\Item\ItemRepository;
use App\Items\Domain\Item\Turn;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Items, Application: handles PassTurnCommand.
 */
#[AsCommandHandler]
final readonly class PassTurnHandler
{
	public function __construct(
		private ItemRepository $items,
		private Clock $clock,
	) {
	}

	/**
	 * @throws NotFound    when the item is not in that project
	 * @throws IllegalMove when the item is closed
	 */
	public function __invoke(PassTurnCommand $command): void
	{
		$item = $this->items->get(ItemId::fromString($command->itemId), ProjectId::fromString($command->projectId));
		$turn = Turn::from($command->turn);
		if ($item->turn() === $turn) {
			return;
		}
		$item->handTo($turn, $this->clock->now());
		$this->items->save($item);
	}
}
