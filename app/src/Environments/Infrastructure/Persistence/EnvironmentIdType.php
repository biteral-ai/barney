<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Persistence;

use App\Environments\Domain\Environment\EnvironmentId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Environments, Infrastructure: the `environment_id` column type.
 */
final class EnvironmentIdType extends UuidType
{
	protected function idClass(): string
	{
		return EnvironmentId::class;
	}
}
