<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;

/**
 * Providers, Application: handles RefreshModelsCommand: one CheckCredentialCommand per provider
 * with a credential.
 */
#[AsCommandHandler]
final readonly class RefreshModelsHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private CommandBus $commands,
	) {
	}

	public function __invoke(RefreshModelsCommand $command): void
	{
		foreach ($this->providers->all() as $provider) {
			if (null !== $provider->encryptedCredential()) {
				$this->commands->dispatch(new CheckCredentialCommand($provider->key()));
			}
		}
	}
}
