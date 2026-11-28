<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Folder\FolderId;
use App\Jobs\Domain\Folder\FolderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: handles RemoveFolderCommand.
 */
#[AsCommandHandler]
final readonly class RemoveFolderHandler
{
	public function __construct(
		private FolderRepository $folders,
	) {
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(RemoveFolderCommand $command): void
	{
		$this->folders->remove($this->folders->get(FolderId::fromString($command->folderId), ProjectId::fromString($command->projectId)));
	}
}
