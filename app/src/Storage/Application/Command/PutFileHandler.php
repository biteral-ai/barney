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
 * Storage, Application: handles PutFileCommand.
 */
#[AsCommandHandler]
final readonly class PutFileHandler
{
	public function __construct(
		private StorageAccess $access,
		private ObjectStore $store,
	) {
	}

	/**
	 * @throws StorageNotConnected
	 * @throws StorageRefused
	 * @throws \ValueError         when the folder is not one of Barney's
	 */
	public function __invoke(PutFileCommand $command): void
	{
		$this->store->put($this->access->bucket(), StorageAccess::path(Folder::from($command->folder), $command->name), $command->body, $command->contentType);
	}
}
