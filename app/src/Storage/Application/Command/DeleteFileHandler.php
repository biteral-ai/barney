<?php

declare(strict_types=1);

namespace App\Storage\Application\Command;

use App\Shared\Application\Bus\AsCommandHandler;
use App\Storage\Application\Port\ObjectStore;
use App\Storage\Application\Port\StorageRefused;
use App\Storage\Application\StorageAccess;
use App\Storage\Domain\Folder;
use App\Storage\Domain\StorageNotConnected;

/**
 * Storage, Application: handles DeleteFileCommand.
 */
#[AsCommandHandler]
final readonly class DeleteFileHandler
{
	public function __construct(
		private StorageAccess $access,
		private ObjectStore $store,
	) {
	}

	/**
	 * @throws StorageNotConnected
	 * @throws StorageRefused
	 */
	public function __invoke(DeleteFileCommand $command): void
	{
		$this->store->delete($this->access->bucket(), StorageAccess::path(Folder::from($command->folder), $command->name));
	}
}
