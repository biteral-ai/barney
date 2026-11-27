<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Persistence;

use App\Runs\Domain\Turn\TurnId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Runs, Infrastructure: the `turn_id` column type.
 */
final class TurnIdType extends UuidType
{
	protected function idClass(): string
	{
		return TurnId::class;
	}
}
