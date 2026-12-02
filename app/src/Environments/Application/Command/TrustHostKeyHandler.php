<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Environments\Domain\Environment\HostKeyNotConfirmed;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles TrustHostKeyCommand. The clone is asked for first, so
 * nothing changes while another step runs; then the environment trusts the key and the worker
 * clones with it.
 */
#[AsCommandHandler]
final readonly class TrustHostKeyHandler
{
	public function __construct(private StepStarter $starter)
	{
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws HostKeyNotConfirmed      no key read, or another than the one shown
	 */
	public function __invoke(TrustHostKeyCommand $command): void
	{
		$this->starter->queue($command->project, EnvironmentSteps::CLONE, static fn (Environment $environment) => $environment->trustHostKey($command->fingerprint));
	}
}
