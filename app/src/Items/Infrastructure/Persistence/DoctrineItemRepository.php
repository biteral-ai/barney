<?php

declare(strict_types=1);

namespace App\Items\Infrastructure\Persistence;

use App\Items\Domain\Item\Item;
use App\Items\Domain\Item\ItemId;
use App\Items\Domain\Item\ItemRepository;
use App\Items\Domain\Item\Phase;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Items, Infrastructure: items in the database (table `items_item`).
 *
 * Every read filters by project in the query itself, never after loading, so an item of another
 * project is never even read.
 */
final readonly class DoctrineItemRepository implements ItemRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function save(Item $item): void
	{
		$this->entities->persist($item);
		$this->entities->flush();
	}

	public function get(ItemId $id, ProjectId $projectId): Item
	{
		$item = $this->entities->getRepository(Item::class)->findOneBy(['id' => $id, 'projectId' => $projectId]);

		return $item ?? throw new NotFound('No such item.');
	}

	public function unshippedIn(ProjectId $projectId): array
	{
		/** @var list<Item> $items */
		$items = $this->entities->createQueryBuilder()
			->select('item')
			->from(Item::class, 'item')
			->where('item.projectId = :project')
			->andWhere('item.phase <> :shipped')
			->orderBy('item.waitingSince', 'ASC')
			->setParameter('project', $projectId, 'project_id')
			->setParameter('shipped', Phase::Shipped->value)
			->getQuery()
			->getResult();

		return $items;
	}
}
