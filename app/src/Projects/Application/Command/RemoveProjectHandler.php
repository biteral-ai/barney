<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Projects\Application\Event\ProjectRemoved;
use App\Projects\Application\Event\ProjectRemoving;
use App\Projects\Domain\Project\ProjectKey;
use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\EventBus;
use App\Shared\Domain\Exception\NotFound;

/**
 * Projects, Application: handles RemoveProjectCommand, in one transaction: ProjectRemoving first,
 * for any context to refuse before anything changes, then ProjectRemoved, for every context to
 * delete what it holds of the project, then the project. Its logo stays in the bucket, for the backups that point at it.
 */
#[AsCommandHandler]
final readonly class RemoveProjectHandler
{
	public function __construct(
		private ProjectRepository $projects,
		private EventBus $events,
	) {
	}

	/**
	 * @throws NotFound when there is no such project
	 */
	public function __invoke(RemoveProjectCommand $command): void
	{
		$project = $this->projects->findByKey(ProjectKey::fromString($command->projectKey)) ?? throw new NotFound('No such project.');
		$this->events->publish(new ProjectRemoving($project->id()->toString(), (string) $project->key()));
		$this->events->publish(new ProjectRemoved($project->id()->toString(), (string) $project->key()));
		$this->projects->remove($project);
	}
}
