<?php

declare(strict_types=1);

namespace App\Environments\Application\Event;

use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Projects\Application\Event\ProjectRemoving;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: a project is not removed while a step runs in its environment (a
 * build, a clone, its setup): the step would come back to an environment gone.
 */
#[AsEventHandler]
final readonly class ProjectRemovingHandler
{
	public function __construct(
		private EnvironmentRepository $environments,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentBusy
	 */
	public function __invoke(ProjectRemoving $event): void
	{
		$environment = $this->environments->ofProject(ProjectId::fromString($event->projectId));
		if (null !== $environment && $environment->isBusy($this->clock->now())) {
			throw EnvironmentBusy::with((string) $environment->activity());
		}
	}
}
