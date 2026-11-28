<?php

declare(strict_types=1);

namespace App\Jobs\Infrastructure\Persistence;

use App\Jobs\Domain\Folder\FolderId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Jobs, Infrastructure: the `folder_id` column type.
 */
final class FolderIdType extends UuidType
{
	protected function idClass(): string
	{
		return FolderId::class;
	}
}
