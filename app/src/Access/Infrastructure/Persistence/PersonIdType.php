<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Persistence;

use App\Access\Domain\Person\PersonId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Access, Infrastructure: the `person_id` column type.
 */
final class PersonIdType extends UuidType
{
	protected function idClass(): string
	{
		return PersonId::class;
	}
}
