<?php

declare(strict_types=1);

namespace App\Projects\Application\Event;

use App\Shared\Application\Bus\DomainEvent;

/**
 * Projects, Application: a project is being removed (RemoveProjectHandler), every context having
 * let it go (ProjectRemoving). Published inside the removal's transaction, before the project
 * goes: each context deletes what it holds of the project.
 */
final readonly class ProjectRemoved implements DomainEvent
{
	public function __construct(
		public string $projectId,
		public string $projectKey,
	) {
	}
}
