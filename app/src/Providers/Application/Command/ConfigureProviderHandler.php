<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\Event\ProgramUpdated;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderId;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\EventBus;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: handles ConfigureProviderCommand. Another version of an existing
 * provider's program is announced (ProgramUpdated), for its environments to be rebuilt with it.
 */
#[AsCommandHandler]
final readonly class ConfigureProviderHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
		private Clock $clock,
		private EventBus $events,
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
			$this->providers->add(Provider::add(ProviderId::generate(), $command->key, $command->key, $kind, $command->version, $checksum, $this->clock->now()));

			return;
		}
		$before = $provider->version();
		$provider->pin($command->version, $checksum);
		$this->providers->save($provider);
		if ($before !== $command->version) {
			$this->events->publish(new ProgramUpdated($command->key, $command->version));
		}
	}
}
