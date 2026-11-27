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
 * Projects, Presentation: the project selector in the navigation (`<twig:Projects:ProjectSwitcher />`).
 *
 * Lists every project and marks the current one; choosing another posts to
 * ChooseProjectController. Template: templates/components/Projects/ProjectSwitcher.html.twig.
 */
#[AsTwigComponent('Projects:ProjectSwitcher', template: 'components/Projects/ProjectSwitcher.html.twig')]
final class ProjectSwitcher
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
