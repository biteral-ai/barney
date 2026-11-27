<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

/**
 * Runs, Application read model: an item's turns, oldest first, and what they cost together.
 */
final readonly class ItemTurnsView
{
	/**
	 * @param list<TurnView> $turns
	 */
	public function __construct(
		public array $turns,
		public int $totalTokens,
	) {
	}

	public function open(): ?TurnView
	{
		foreach ($this->turns as $turn) {
			if ($turn->isOpen()) {
				return $turn;
			}
		}

		return null;
	}
}
