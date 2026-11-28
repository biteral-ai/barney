<?php

declare(strict_types=1);

namespace App\Storage\Domain\Connection;

/**
 * Storage, Domain port: where the installation's bucket connection is kept.
 */
interface StorageConnectionRepository
{
	public function find(): ?StorageConnection;

	public function save(StorageConnection $connection): void;

	public function remove(StorageConnection $connection): void;
}
