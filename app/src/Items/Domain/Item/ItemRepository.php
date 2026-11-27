<?php

declare(strict_types=1);

namespace App\Items\Domain\Item;

use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Items, Domain port: where items are kept.
 *
 * Every read takes the project: an item is never found outside its own project, which is what
 * keeps one project's work from ever showing in another's.
 */
interface ItemRepository
{
	public function save(Item $item): void;

	/**
	 * @throws NotFound when there is no such item in this project
	 */
	public function get(ItemId $id, ProjectId $projectId): Item;

	/**
	 * The project's items that are not shipped, oldest wait first.
	 *
	 * @return list<Item>
	 */
	public function unshippedIn(ProjectId $projectId): array;
}
