<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\CredentialPolicy;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;

/**
 * Providers, Application: handles SetProviderCredentialCommand, by CredentialPolicy's rules, and
 * queues the new credential's check (CheckCredentialCommand).
 */
#[AsCommandHandler]
final readonly class SetProviderCredentialHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private CredentialPolicy $credentials,
		private CommandBus $commands,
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
		$this->commands->dispatch(new CheckCredentialCommand($command->key));
	}
}
