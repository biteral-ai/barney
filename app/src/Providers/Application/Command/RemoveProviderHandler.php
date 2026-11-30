<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\Port\ProviderUsers;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Providers, Application: handles RemoveProviderCommand. The provider goes with its credential;
 * its past turns and their cost stay in the ledger, under its key.
 */
#[AsCommandHandler]
final readonly class RemoveProviderHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private ProviderUsers $users,
	) {
	}

	/**
	 * @throws ProviderNotReady when there is no such provider
	 * @throws ProviderInUse    while a project uses it
	 */
	public function __invoke(RemoveProviderCommand $command): void
	{
		$provider = $this->providers->findByKey($command->key) ?? throw ProviderNotReady::unknown($command->key);
		$projects = $this->users->projectsUsing($command->key);
		if ([] !== $projects) {
			throw ProviderInUse::by($projects);
		}
		$this->providers->remove($provider);
	}
}
