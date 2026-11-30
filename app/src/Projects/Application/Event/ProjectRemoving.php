<?php

declare(strict_types=1);

namespace App\Projects\Application\Event;

use App\Shared\Application\Bus\DomainEvent;

/**
 * Projects, Application: a project is about to be removed (RemoveProjectHandler). A context that
 * cannot let it go now (a turn or a step of it still running) throws, and nothing is removed;
 * subscribers change nothing. ProjectRemoved follows once every one has let it go.
 */
final readonly class ProjectRemoving implements DomainEvent
{
	public function __construct(
		public string $projectId,
		public string $projectKey,
	) {
	}
}
