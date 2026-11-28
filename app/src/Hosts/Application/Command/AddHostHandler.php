<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Hosts\Application\Port\KeyPairs;
use App\Hosts\Domain\Host\DuplicateHostKey;
use App\Hosts\Domain\Host\Host;
use App\Hosts\Domain\Host\HostId;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;
use App\Shared\Domain\Time\Clock;

/**
 * Hosts, Application: handles AddHostCommand. The private key is encrypted before it is stored
 * and never leaves Barney.
 */
#[AsCommandHandler]
final readonly class AddHostHandler
{
	public function __construct(
		private HostRepository $hosts,
		private KeyPairs $keyPairs,
		private Secrets $secrets,
		private Clock $clock,
	) {
	}

	/**
	 * @throws DuplicateHostKey
	 * @throws \InvalidArgumentException
	 */
	public function __invoke(AddHostCommand $command): HostId
	{
		$key = HostKey::fromString($command->key);
		if (null !== $this->hosts->findByKey($key)) {
			throw DuplicateHostKey::of($key);
		}
		$pair = $this->keyPairs->generate('barney@'.$key);
		$host = Host::register(
			HostId::generate(),
			$key,
			$command->name,
			$command->address,
			$command->port,
			$command->user,
			$this->secrets->encrypt($pair->privateKey),
			$pair->publicKey,
			$this->clock->now(),
		);
		$this->hosts->add($host);

		return $host->id();
	}
}
