<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Environments\Domain\Environment\Service;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles ChooseServicesCommand. The host ports and names the other
 * environments on the same work host use are taken there, so a project gets the next port free and
 * a name answered by another is refused.
 */
#[AsCommandHandler]
final readonly class ChooseServicesHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private EnvironmentRepository $environments,
		private StepStarter $starter,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws TurnRunning
	 * @throws \InvalidArgumentException a service twice, a name or port taken, a wrong value
	 */
	public function __invoke(ChooseServicesCommand $command): void
	{
		$environment = $this->step->environmentOf($command->project);
		$ports = [];
		$names = [];
		foreach ($this->environments->all() as $other) {
			if ($other->hostId() !== $environment->hostId() || $other->projectKey() === $environment->projectKey()) {
				continue;
			}
			foreach ($other->services() as $service) {
				if ($service->byPort() && null !== $service->hostPort) {
					$ports[] = $service->hostPort;
				}
				if ($service->exposed) {
					array_push($names, ...$service->routes());
				}
			}
		}
		$added = null === $command->added ? null : new Service($command->added['name'], $command->added['port'], $command->added['names'], $command->added['secure'], exposed: true);
		$environment->chooseServices($command->choices, $added, $command->removed, $ports, $names);
		$id = $command->rebuild && $environment->rebuildNeeded() ? $this->starter->beginOn($environment, EnvironmentSteps::CREATE) : null;
		$this->step->save($environment);
		if (null !== $id) {
			$this->starter->queueFor($environment, EnvironmentSteps::CREATE, $id);
		}
	}
}
