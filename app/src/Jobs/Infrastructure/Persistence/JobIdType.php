<?php

declare(strict_types=1);

namespace App\Jobs\Infrastructure\Persistence;

use App\Jobs\Domain\Job\JobId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Jobs, Infrastructure: the `job_id` column type.
 */
final class JobIdType extends UuidType
{
	protected function idClass(): string
	{
		return JobId::class;
	}
}
