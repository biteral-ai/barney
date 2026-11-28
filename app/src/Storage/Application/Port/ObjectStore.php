<?php

declare(strict_types=1);

namespace App\Storage\Application\Port;

use App\Shared\Domain\Exception\NotFound;

/**
 * Storage, Application port: the S3 protocol, spoken to whichever service the installation uses.
 * Every key here is relative to the bucket's prefix. A service that cannot be reached, or that
 * refuses, raises StorageRefused with a sentence a person can act on.
 */
interface ObjectStore
{
	/**
	 * @throws StorageRefused
	 */
	public function put(Bucket $bucket, string $key, string $body, string $contentType): void;

	/**
	 * @return array{body: string, contentType: string}
	 *
	 * @throws NotFound       when there is no such object
	 * @throws StorageRefused
	 */
	public function get(Bucket $bucket, string $key): array;

	/**
	 * Removes the object; nothing happens when there is none.
	 *
	 * @throws StorageRefused
	 */
	public function delete(Bucket $bucket, string $key): void;

	/**
	 * Every object whose key starts with the given folder path, keys relative to the prefix.
	 *
	 * @return list<StoredObject>
	 *
	 * @throws StorageRefused
	 */
	public function list(Bucket $bucket, string $folder): array;
}
