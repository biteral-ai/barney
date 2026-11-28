<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Twig;

use App\Projects\Application\Port\CurrentProject;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Projects\Application\Query\ProjectView;
use App\Projects\Presentation\Http\ChooseProjectController;
use App\Shared\Application\Bus\QueryBus;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Projects, Presentation: the projects manager (`<twig:Projects:Manager />`), a dialog opened from
 * the project at the top of the left column: every project, the current one marked; choosing a
 * row posts to ChooseProjectController; and a project can be added.
 * Template: templates/components/Projects/Manager.html.twig.
 */
#[AsTwigComponent('Projects:Manager', template: 'components/Projects/Manager.html.twig')]
final class ProjectsManager
{
	public const string CSRF_ID = ChooseProjectController::CSRF_ID;

	public function __construct(
		private readonly QueryBus $queries,
		private readonly CurrentProject $current,
	) {
	}

	/**
	 * @return list<ProjectView>
	 */
	public function projects(): array
	{
		return $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects;
	}

	public function current(): ?ProjectView
	{
		return $this->current->get();
	}
}
