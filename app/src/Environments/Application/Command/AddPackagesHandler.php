<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles AddPackagesCommand. The rebuild is asked for first, so
 * nothing changes while another step runs; then the environment takes the packages (keeping the
 * stage it reached) and the worker rebuilds the container, keeping its volumes.
 */
#[AsCommandHandler]
final readonly class AddPackagesHandler
{
	public function __construct(private StepStarter $starter)
	{
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws TurnRunning
	 * @throws \InvalidArgumentException nothing to add, or a name that is not a package's
	 */
	public function __invoke(AddPackagesCommand $command): void
	{
		$this->starter->queue($command->project, EnvironmentSteps::CREATE, static fn (Environment $environment) => $environment->addPackages($command->packages));
	}
}
