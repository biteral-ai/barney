<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Folder\FolderId;
use App\Jobs\Domain\Folder\FolderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: handles RenameFolderCommand.
 */
#[AsCommandHandler]
final readonly class RenameFolderHandler
{
	public function __construct(
		private FolderRepository $folders,
	) {
	}

	/**
	 * @throws NotFound
	 * @throws \InvalidArgumentException when the name is empty or too long
	 */
	public function __invoke(RenameFolderCommand $command): void
	{
		$folder = $this->folders->get(FolderId::fromString($command->folderId), ProjectId::fromString($command->projectId));
		$folder->rename($command->name);
		$this->folders->save($folder);
	}
}
