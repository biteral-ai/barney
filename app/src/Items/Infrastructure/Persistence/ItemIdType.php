<?php

declare(strict_types=1);

namespace App\Items\Infrastructure\Persistence;

use App\Items\Domain\Item\ItemId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Items, Infrastructure: the `item_id` column type.
 */
final class ItemIdType extends UuidType
{
	protected function idClass(): string
	{
		return ItemId::class;
	}
}
