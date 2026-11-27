<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: handles ReportLimitsCommand.
 */
#[AsCommandHandler]
final readonly class ReportLimitsHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private Clock $clock,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(ReportLimitsCommand $command): void
	{
		$provider = $this->providers->findByKey($command->key) ?? throw ProviderNotReady::unknown($command->key);
		$limits = $command->limits;
		$provider->reportLimits($limits->weeklyUtilization, $limits->weeklyResetsAt, $limits->sessionUtilization, $limits->sessionResetsAt, $this->clock->now());
		$this->providers->save($provider);
	}
}
