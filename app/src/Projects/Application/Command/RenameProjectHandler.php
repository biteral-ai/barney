<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Projects\Domain\Project\ProjectKey;
use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;

/**
 * Projects, Application: handles RenameProjectCommand.
 */
#[AsCommandHandler]
final readonly class RenameProjectHandler
{
	public function __construct(
		private ProjectRepository $projects,
	) {
	}

	/**
	 * @throws NotFound                  when there is no such project
	 * @throws \InvalidArgumentException an empty or too long name
	 */
	public function __invoke(RenameProjectCommand $command): void
	{
		$project = $this->projects->findByKey(ProjectKey::fromString($command->projectKey)) ?? throw new NotFound('No such project.');
		$project->rename($command->name);
		$this->projects->save($project);
	}
}
