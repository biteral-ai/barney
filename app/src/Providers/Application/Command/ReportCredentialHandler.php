<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: handles ReportCredentialCommand.
 */
#[AsCommandHandler]
final readonly class ReportCredentialHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private Clock $clock,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(ReportCredentialCommand $command): void
	{
		$provider = $this->providers->findByKey($command->key) ?? throw ProviderNotReady::unknown($command->key);
		if ($command->refused) {
			$provider->credentialRefused($this->clock->now(), $command->reason);
		} elseif (null !== $command->rejection) {
			$provider->turnRejected($command->rejection, $this->clock->now());
		} else {
			$provider->credentialAccepted();
		}
		$this->providers->save($provider);
	}
}
