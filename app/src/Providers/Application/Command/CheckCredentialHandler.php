<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: handles CheckCredentialCommand. The provider shows the check under way
 * until the quick worker ends it; no request waits on the provider.
 */
#[AsCommandHandler]
final readonly class CheckCredentialHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(CheckCredentialCommand $command): void
	{
		$provider = $this->providers->findByKey($command->key) ?? throw ProviderNotReady::unknown($command->key);
		if (null === $provider->encryptedCredential()) {
			throw ProviderNotReady::noCredential($command->key);
		}
		$provider->checkQueued($this->clock->now());
		$this->providers->save($provider);
		$this->work->queue(new CheckCredentialWork($command->key));
	}
}
