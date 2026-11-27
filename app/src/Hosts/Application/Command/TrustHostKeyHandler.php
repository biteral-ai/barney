<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostKeyAlreadyPinned;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Hosts, Application: handles TrustHostKeyCommand.
 */
#[AsCommandHandler]
final readonly class TrustHostKeyHandler
{
	public function __construct(private HostRepository $hosts)
	{
	}

	/**
	 * @throws HostNotReady
	 * @throws HostKeyAlreadyPinned
	 */
	public function __invoke(TrustHostKeyCommand $command): void
	{
		$host = $this->hosts->findByKey(HostKey::fromString($command->host)) ?? throw HostNotReady::unknown($command->host);
		$host->pinHostKey($command->key, $command->fingerprint);
		$this->hosts->save($host);
	}
}
