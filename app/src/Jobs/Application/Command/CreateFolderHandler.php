<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Folder\Folder;
use App\Jobs\Domain\Folder\FolderId;
use App\Jobs\Domain\Folder\FolderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Jobs, Application: handles CreateFolderCommand.
 */
#[AsCommandHandler]
final readonly class CreateFolderHandler
{
	public function __construct(
		private FolderRepository $folders,
		private Clock $clock,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the name is empty or too long
	 */
	public function __invoke(CreateFolderCommand $command): FolderId
	{
		$folder = Folder::create(FolderId::generate(), ProjectId::fromString($command->projectId), $command->name, $this->clock->now());
		$this->folders->save($folder);

		return $folder->id();
	}
}
