<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: handles RecordSpendingCommand.
 */
#[AsCommandHandler]
final readonly class RecordSpendingHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private Clock $clock,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 * @throws \InvalidArgumentException when the cost is negative
	 */
	public function __invoke(RecordSpendingCommand $command): void
	{
		$provider = $this->providers->findByKey($command->key) ?? throw ProviderNotReady::unknown($command->key);
		$provider->spend($command->dollars, $this->clock->now());
		$this->providers->save($provider);
	}
}
