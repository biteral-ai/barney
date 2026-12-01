<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Environments\Domain\Environment\HostKeyNotConfirmed;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles TrustHostKeyCommand. The environment is marked busy with the
 * clone first, so nothing changes while another step runs; then it trusts the key and the worker
 * clones with it.
 */
#[AsCommandHandler]
final readonly class TrustHostKeyHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws HostKeyNotConfirmed      no key read, or another than the one shown
	 */
	public function __invoke(TrustHostKeyCommand $command): void
	{
		$environment = $this->step->environmentOf($command->project);
		$environment->begin(EnvironmentSteps::CLONE, $this->clock->now());
		$environment->trustHostKey($command->fingerprint);
		$this->step->save($environment);
		$this->work->queue(new EnvironmentStepWork($command->project, EnvironmentSteps::CLONE));
	}
}
