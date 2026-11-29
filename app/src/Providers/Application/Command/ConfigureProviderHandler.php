<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderId;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: handles ConfigureProviderCommand.
 */
#[AsCommandHandler]
final readonly class ConfigureProviderHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
		private Clock $clock,
	) {
	}

	/**
	 * @throws \InvalidArgumentException
	 * @throws \RuntimeException         when the release cannot be found
	 */
	public function __invoke(ConfigureProviderCommand $command): void
	{
		$kind = ProviderKind::tryFrom($command->kind) ?? throw new \InvalidArgumentException('Unknown kind of provider "'.$command->kind.'".');
		$checksum = $this->programs->for($kind)->releaseChecksum($command->version);
		$provider = $this->providers->findByKey($command->key);
		if (null === $provider) {
			$this->providers->add(Provider::add(ProviderId::generate(), $command->key, $command->key, $kind, $command->version, $checksum, $command->model, $this->clock->now()));

			return;
		}
		$provider->pin($command->version, $checksum, $command->model);
		$this->providers->save($provider);
	}
}
