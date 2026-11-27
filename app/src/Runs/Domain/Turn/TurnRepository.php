<?php

declare(strict_types=1);

namespace App\Runs\Domain\Turn;

/**
 * Runs, Domain port: where turns are kept.
 */
interface TurnRepository
{
	public function add(Turn $turn): void;

	public function save(Turn $turn): void;

	public function find(TurnId $id): ?Turn;

	/**
	 * The item's turns, oldest first.
	 *
	 * @return list<Turn>
	 */
	public function ofItem(string $itemId): array;
}
