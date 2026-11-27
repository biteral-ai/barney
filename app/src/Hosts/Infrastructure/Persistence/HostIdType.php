<?php

declare(strict_types=1);

namespace App\Hosts\Infrastructure\Persistence;

use App\Hosts\Domain\Host\HostId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Hosts, Infrastructure: the `host_id` column type.
 */
final class HostIdType extends UuidType
{
	protected function idClass(): string
	{
		return HostId::class;
	}
}
