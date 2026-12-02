<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles SwitchProviderCommand. The rebuild is asked for first, so a
 * switch while another step runs changes nothing; then the environment takes the provider
 * (keeping the stage it reached) and the worker rebuilds the container, keeping its volumes.
 */
#[AsCommandHandler]
final readonly class SwitchProviderHandler
{
	public function __construct(private StepStarter $starter)
	{
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws TurnRunning
	 */
	public function __invoke(SwitchProviderCommand $command): void
	{
		$this->starter->queue($command->project, EnvironmentSteps::CREATE, static fn (Environment $environment) => $environment->useProvider($command->provider));
	}
}
