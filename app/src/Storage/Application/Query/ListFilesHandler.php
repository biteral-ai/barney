<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

use App\Shared\Application\Bus\AsQueryHandler;
use App\Storage\Application\Port\ObjectStore;
use App\Storage\Application\Port\StorageRefused;
use App\Storage\Application\StorageAccess;
use App\Storage\Domain\Folder;
use App\Storage\Domain\StorageNotConnected;

/**
 * Storage, Application: handles ListFilesQuery.
 */
#[AsQueryHandler]
final readonly class ListFilesHandler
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
	public function __invoke(ListFilesQuery $query): FilesView
	{
		$folder = Folder::from($query->folder);
		$bucket = $this->access->bucket();
		$start = \strlen($folder->value.'/');
		$files = [];
		foreach ($this->store->list($bucket, $folder->value.'/') as $object) {
			$files[] = ['name' => substr($object->key, $start), 'size' => $object->size, 'modifiedAt' => $object->modifiedAt];
		}

		return new FilesView($files);
	}
}
