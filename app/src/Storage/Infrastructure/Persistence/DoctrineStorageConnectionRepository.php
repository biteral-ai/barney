<?php

declare(strict_types=1);

namespace App\Storage\Infrastructure\Persistence;

use App\Storage\Domain\Connection\StorageConnection;
use App\Storage\Domain\Connection\StorageConnectionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Storage, Infrastructure: the bucket connection in the database (table `storage_connection`).
 */
final readonly class DoctrineStorageConnectionRepository implements StorageConnectionRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function find(): ?StorageConnection
	{
		return $this->entities->find(StorageConnection::class, StorageConnection::ID);
	}

	public function save(StorageConnection $connection): void
	{
		$this->entities->persist($connection);
		$this->entities->flush();
	}

	public function remove(StorageConnection $connection): void
	{
		$this->entities->remove($connection);
		$this->entities->flush();
	}
}
