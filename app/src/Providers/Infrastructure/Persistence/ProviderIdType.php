<?php

declare(strict_types=1);

namespace App\Providers\Infrastructure\Persistence;

use App\Providers\Domain\Provider\ProviderId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Providers, Infrastructure: the `provider_id` column type.
 */
final class ProviderIdType extends UuidType
{
	protected function idClass(): string
	{
		return ProviderId::class;
	}
}
