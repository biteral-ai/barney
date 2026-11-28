<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Storage\Application\Port\ObjectStore;
use App\Storage\Application\Port\StorageRefused;
use App\Storage\Application\StorageAccess;
use App\Storage\Domain\Folder;
use App\Storage\Domain\StorageNotConnected;

/**
 * Storage, Application: handles FileQuery.
 */
#[AsQueryHandler]
final readonly class FileHandler
{
	public function __construct(
		private StorageAccess $access,
		private ObjectStore $store,
	) {
	}

	/**
	 * @throws NotFound
	 * @throws StorageNotConnected
	 * @throws StorageRefused
	 */
	public function __invoke(FileQuery $query): FileView
	{
		$folder = Folder::tryFrom($query->folder) ?? throw new NotFound('No such folder.');
		try {
			$path = StorageAccess::path($folder, $query->name);
		} catch (\InvalidArgumentException) {
			throw new NotFound('No such file.');
		}
		$object = $this->store->get($this->access->bucket(), $path);

		return new FileView($object['body'], $object['contentType']);
	}
}
