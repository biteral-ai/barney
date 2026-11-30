<?php

declare(strict_types=1);

namespace App\Environments\Application\Event;

use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Application\Command\EnvironmentStepWork;
use App\Environments\Application\Port\TurnsInProgress;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Providers\Application\Event\ProgramUpdated;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: when a provider's program changes version, every built environment
 * that uses the provider is marked to be rebuilt, and the idle ones are rebuilt at once (the
 * container only: the clone and setup are kept). One that is busy, or running a turn, keeps the
 * mark: its page offers the rebuild.
 */
#[AsEventHandler]
final readonly class ProgramUpdatedHandler
{
	public function __construct(
		private EnvironmentRepository $environments,
		private TurnsInProgress $turns,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	public function __invoke(ProgramUpdated $event): void
	{
		$now = $this->clock->now();
		foreach ($this->environments->all() as $environment) {
			if ($event->provider !== $environment->providerKey()) {
				continue;
			}
			$environment->programUpdated();
			$rebuild = $environment->rebuildNeeded() && !$environment->isBusy($now) && !$this->turns->isRunning($environment->projectKey());
			if ($rebuild) {
				$environment->begin(EnvironmentSteps::CREATE, $now);
			}
			$this->environments->save($environment);
			if ($rebuild) {
				$this->work->queue(new EnvironmentStepWork($environment->projectKey(), EnvironmentSteps::CREATE));
			}
		}
	}
}
