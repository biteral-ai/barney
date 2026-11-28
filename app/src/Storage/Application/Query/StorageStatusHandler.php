<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

use App\Shared\Application\Bus\AsQueryHandler;
use App\Storage\Domain\Connection\StorageConnectionRepository;

/**
 * Storage, Application: handles StorageStatusQuery.
 */
#[AsQueryHandler]
final readonly class StorageStatusHandler
{
	public function __construct(private StorageConnectionRepository $connections)
	{
	}

	public function __invoke(StorageStatusQuery $query): StorageStatusView
	{
		$connection = $this->connections->find();
		if (null === $connection) {
			return new StorageStatusView(false);
		}

		return new StorageStatusView(true, $connection->service()->value, $connection->service()->accountIn($connection->endpoint()), $connection->endpoint(), $connection->region(), $connection->bucket(), $connection->accessKeyId(), $connection->isPathStyle(), $connection->prefix(), $connection->checkedAt());
	}
}
