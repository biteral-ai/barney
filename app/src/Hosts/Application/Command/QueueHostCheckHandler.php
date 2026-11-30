<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Time\Clock;

/**
 * Hosts, Application: handles QueueHostCheckCommand.
 */
#[AsCommandHandler]
final readonly class QueueHostCheckHandler
{
	public function __construct(
		private HostRepository $hosts,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	/**
	 * @throws HostNotReady
	 */
	public function __invoke(QueueHostCheckCommand $command): void
	{
		$host = $this->hosts->findByKey(HostKey::fromString($command->host)) ?? throw HostNotReady::unknown($command->host);
		$host->checkQueued($this->clock->now());
		$this->hosts->save($host);
		$this->work->queue(new CheckHostWork($command->host));
	}
}
