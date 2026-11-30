<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;

/**
 * Hosts, Application: handles RemoveHostImageCommand. The file stays in the bucket, for the
 * backups that point at it (see SetHostImageHandler).
 */
#[AsCommandHandler]
final readonly class RemoveHostImageHandler
{
	public function __construct(private HostRepository $hosts)
	{
	}

	/**
	 * @throws NotFound when there is no such host
	 */
	public function __invoke(RemoveHostImageCommand $command): void
	{
		$host = $this->hosts->findByKey(HostKey::fromString($command->hostKey)) ?? throw new NotFound('No such host.');
		if (null === $host->image()) {
			return;
		}
		$host->showImage(null);
		$this->hosts->save($host);
	}
}
