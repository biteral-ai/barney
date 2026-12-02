<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Hosts\Application\Port\HostFiles;
use App\Hosts\Application\Port\HostUsers;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;

/**
 * Hosts, Application: handles RemoveHostCommand. The host's picture stays in the bucket, for the
 * backups that point at it (as RemoveHostImageHandler leaves it); what Barney kept on its own disk
 * to reach the host (its private key, opened) is deleted.
 */
#[AsCommandHandler]
final readonly class RemoveHostHandler
{
	public function __construct(
		private HostRepository $hosts,
		private HostUsers $users,
		private HostFiles $files,
	) {
	}

	/**
	 * @throws NotFound  when there is no such host
	 * @throws HostInUse while a project's environment is on it
	 */
	public function __invoke(RemoveHostCommand $command): void
	{
		$host = $this->hosts->findByKey(HostKey::fromString($command->hostKey)) ?? throw new NotFound('No such host.');
		$projects = $this->users->projectsOn($host->id()->toString());
		if ([] !== $projects) {
			throw HostInUse::by($projects);
		}
		$this->hosts->remove($host);
		$this->files->forget($host->key()->value);
	}
}
