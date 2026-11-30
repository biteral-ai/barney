<?php

declare(strict_types=1);

namespace App\Environments\Application\Event;

use App\Environments\Application\Command\RemoveContainerWork;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Projects\Application\Event\ProjectRemoved;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Environments, Application: a project being removed takes its environment with it, and its
 * container, image, volumes and network are removed from the host in the background
 * (RemoveContainerWork, queued in the same transaction: an undone removal queues nothing).
 * ProjectRemovingHandler has made sure no step runs there.
 */
#[AsEventHandler]
final readonly class ProjectRemovedHandler
{
	public function __construct(
		private EnvironmentRepository $environments,
		private WorkQueue $work,
	) {
	}

	public function __invoke(ProjectRemoved $event): void
	{
		$environment = $this->environments->ofProject(ProjectId::fromString($event->projectId));
		if (null === $environment) {
			return;
		}
		$this->environments->remove($environment);
		$this->work->queue(new RemoveContainerWork($environment->hostId(), $environment->projectKey(), $environment->containerName(), $environment->imageName(), array_values($environment->volumes())));
	}
}
