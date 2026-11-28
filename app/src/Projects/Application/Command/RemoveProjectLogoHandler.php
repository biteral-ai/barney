<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Projects, Application: handles RemoveProjectLogoCommand. The file stays in the bucket, for the
 * backups that point at it (see SetProjectLogoHandler).
 */
#[AsCommandHandler]
final readonly class RemoveProjectLogoHandler
{
	public function __construct(
		private ProjectRepository $projects,
	) {
	}

	/**
	 * @throws NotFound when there is no such project
	 */
	public function __invoke(RemoveProjectLogoCommand $command): void
	{
		$project = $this->projects->find(ProjectId::fromString($command->projectId)) ?? throw new NotFound('No such project.');
		if (null === $project->logo()) {
			return;
		}
		$project->showLogo(null);
		$this->projects->save($project);
	}
}
