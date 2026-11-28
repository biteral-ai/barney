<?php

declare(strict_types=1);

namespace App\Storage\Application\Command;

use App\Shared\Application\Bus\AsCommandHandler;
use App\Storage\Domain\Connection\StorageConnectionRepository;

/**
 * Storage, Application: handles DisconnectStorageCommand.
 */
#[AsCommandHandler]
final readonly class DisconnectStorageHandler
{
	public function __construct(private StorageConnectionRepository $connections)
	{
	}

	public function __invoke(DisconnectStorageCommand $command): void
	{
		$connection = $this->connections->find();
		if (null !== $connection) {
			$this->connections->remove($connection);
		}
	}
}
