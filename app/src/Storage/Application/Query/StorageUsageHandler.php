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
 * Storage, Application: handles StorageUsageQuery, listing each of Barney's folders (under the
 * bucket's prefix; anything else in the bucket is not Barney's to count).
 */
#[AsQueryHandler]
final readonly class StorageUsageHandler
{
	public function __construct(
		private StorageAccess $access,
		private ObjectStore $store,
	) {
	}

	/**
	 * @throws StorageNotConnected
	 */
	public function __invoke(StorageUsageQuery $query): StorageUsageView
	{
		$bucket = $this->access->bucket();
		$folders = [];
		try {
			foreach (Folder::cases() as $folder) {
				$objects = $this->store->list($bucket, $folder->value.'/');
				$folders[$folder->value] = ['files' => \count($objects), 'bytes' => array_sum(array_map(static fn ($object): int => $object->size, $objects))];
			}
		} catch (StorageRefused $refused) {
			return new StorageUsageView([], 0, 0, $refused->getMessage());
		}

		return new StorageUsageView($folders, array_sum(array_column($folders, 'files')), array_sum(array_column($folders, 'bytes')));
	}
}
