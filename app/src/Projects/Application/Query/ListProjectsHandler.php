<?php

declare(strict_types=1);

namespace App\Projects\Application\Query;

use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Projects, Application: handles ListProjectsQuery.
 */
#[AsQueryHandler]
final readonly class ListProjectsHandler
{
	public function __construct(private ProjectRepository $projects)
	{
	}

	public function __invoke(ListProjectsQuery $query): ProjectsView
	{
		return new ProjectsView(array_map(ProjectView::of(...), $this->projects->all()));
	}
}
