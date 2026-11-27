<?php

declare(strict_types=1);

namespace App\Projects\Application\Query;

use App\Projects\Domain\Project\Project;

/**
 * Projects, Application read model: one project as other contexts and the interface see it.
 */
final readonly class ProjectView
{
	public function __construct(
		public string $id,
		public string $key,
		public string $name,
	) {
	}

	public static function of(Project $project): self
	{
		return new self($project->id()->toString(), $project->key()->value, $project->name());
	}
}
