<?php

declare(strict_types=1);

namespace App\Projects\Application\Query;

/**
 * Projects, Application read model: every project, in the order they were created.
 */
final readonly class ProjectsView
{
	/**
	 * @param list<ProjectView> $projects
	 */
	public function __construct(public array $projects)
	{
	}
}
