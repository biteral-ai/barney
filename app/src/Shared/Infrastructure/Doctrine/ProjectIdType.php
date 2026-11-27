<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Shared kernel, Infrastructure: the `project_id` column type, used by every context's tables.
 */
final class ProjectIdType extends UuidType
{
	protected function idClass(): string
	{
		return ProjectId::class;
	}
}
