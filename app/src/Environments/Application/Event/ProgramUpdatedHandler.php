<?php

declare(strict_types=1);

namespace App\Environments\Application\Event;

use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Application\Command\StepStarter;
use App\Environments\Application\Command\TurnRunning;
use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Providers\Application\Event\ProgramUpdated;
use App\Shared\Application\Bus\AsEventHandler;

/**
 * Environments, Application: when a provider's program changes version, every built environment
 * that uses the provider is marked to be rebuilt (its image is out of date: no turn runs on it
 * until then), and the idle ones are rebuilt at once (the container only: the clone and setup are
 * kept). One that is busy, or running a turn, keeps the mark: its page says so and offers the
 * rebuild, and the next turn asked of it starts the rebuild itself.
 */
#[AsEventHandler]
final readonly class ProgramUpdatedHandler
{
	public function __construct(
		private EnvironmentRepository $environments,
		private StepStarter $starter,
	) {
	}

	public function __invoke(ProgramUpdated $event): void
	{
		foreach ($this->environments->all() as $environment) {
			if ($event->provider !== $environment->providerKey()) {
				continue;
			}
			$environment->programUpdated();
			$id = null;
			if ($environment->rebuildNeeded()) {
				try {
					$id = $this->starter->beginOn($environment, EnvironmentSteps::CREATE);
				} catch (EnvironmentBusy|TurnRunning) {
				}
			}
			$this->environments->save($environment);
			if (null !== $id) {
				$this->starter->queueFor($environment, EnvironmentSteps::CREATE, $id);
			}
		}
	}
}
