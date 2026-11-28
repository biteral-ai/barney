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
 * Projects, Presentation: the current project at the top of the left column
 * (`<twig:Projects:Header />`): its logo or initial and name; a button opening the list of every
 * project, where choosing one posts to ChooseProjectController, and adding a project; and its menu
 * of the project's own settings. Template: templates/components/Projects/Header.html.twig.
 */
#[AsTwigComponent('Projects:Header', template: 'components/Projects/Header.html.twig')]
final class ProjectHeader
{
	public const string CSRF_ID = ChooseProjectController::CSRF_ID;

	public function __construct(
		private readonly QueryBus $queries,
		private readonly CurrentProject $current,
	) {
	}

	public function current(): ?ProjectView
	{
		return $this->current->get();
	}

	/**
	 * @return list<ProjectView>
	 */
	public function projects(): array
	{
		return $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects;
	}
}
