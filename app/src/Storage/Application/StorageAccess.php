<?php

declare(strict_types=1);

namespace App\Storage\Application;

use App\Shared\Application\Port\Secrets;
use App\Storage\Application\Port\Bucket;
use App\Storage\Domain\Connection\StorageConnection;
use App\Storage\Domain\Connection\StorageConnectionRepository;
use App\Storage\Domain\Folder;
use App\Storage\Domain\StorageNotConnected;

/**
 * Storage, Application: the connected bucket, ready to use, for this context's handlers.
 */
final readonly class StorageAccess
{
	public function __construct(
		private StorageConnectionRepository $connections,
		private Secrets $secrets,
	) {
	}

	/**
	 * @throws StorageNotConnected
	 */
	public function bucket(): Bucket
	{
		$connection = $this->connections->find() ?? throw StorageNotConnected::create();

		return self::of($connection, $this->secrets->decrypt($connection->encryptedSecret()));
	}

	public static function of(StorageConnection $connection, #[\SensitiveParameter] string $secret): Bucket
	{
		return new Bucket($connection->endpoint(), $connection->region(), $connection->bucket(), $connection->accessKeyId(), $secret, $connection->isPathStyle(), $connection->prefix());
	}

	/**
	 * A file's path inside the prefix: its folder, then its name. Names are single path parts.
	 *
	 * @throws \InvalidArgumentException when the name is not a plain file or folder name path
	 */
	public static function path(Folder $folder, string $name): string
	{
		if (1 !== preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$#D', $name) || str_contains($name, '..')) {
			throw new \InvalidArgumentException('Not a file name Barney gives.');
		}

		return $folder->value.'/'.$name;
	}
}
