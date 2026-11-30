<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\CredentialPolicy;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Providers, Application: handles SetProviderCredentialCommand, by CredentialPolicy's rules.
 */
#[AsCommandHandler]
final readonly class SetProviderCredentialHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private CredentialPolicy $credentials,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 * @throws \InvalidArgumentException
	 */
	public function __invoke(SetProviderCredentialCommand $command): void
	{
		$provider = $this->providers->findByKey($command->key) ?? throw ProviderNotReady::unknown($command->key);
		$this->credentials->store($provider, $command->kind, $command->credential);
		$this->providers->save($provider);
	}
}
