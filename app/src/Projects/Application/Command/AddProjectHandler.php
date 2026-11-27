<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Projects\Domain\Project\DuplicateProjectKey;
use App\Projects\Domain\Project\Project;
use App\Projects\Domain\Project\ProjectKey;
use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Projects, Application: handles AddProjectCommand.
 */
#[AsCommandHandler]
final readonly class AddProjectHandler
{
	public function __construct(
		private ProjectRepository $projects,
		private Clock $clock,
	) {
	}

	/**
	 * @throws DuplicateProjectKey
	 * @throws \InvalidArgumentException when the key or the name is not valid
	 */
	public function __invoke(AddProjectCommand $command): ProjectId
	{
		$key = ProjectKey::fromString($command->key);
		if (null !== $this->projects->findByKey($key)) {
			throw DuplicateProjectKey::of($key);
		}
		$project = Project::create(ProjectId::generate(), $key, $command->name, $this->clock->now());
		$this->projects->add($project);

		return $project->id();
	}
}
