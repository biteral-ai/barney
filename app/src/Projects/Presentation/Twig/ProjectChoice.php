<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Twig;

use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Projects\Application\Query\ProjectView;
use App\Projects\Presentation\Http\ChooseProjectController;
use App\Shared\Application\Bus\QueryBus;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Projects, Presentation: every project to choose from, in the left column while none is chosen
 * (`<twig:Projects:Choose />`). Choosing one posts to ChooseProjectController: back to the
 * dashboard when chosen there, on to a new job otherwise. Template:
 * templates/components/Projects/Choose.html.twig.
 */
#[AsTwigComponent('Projects:Choose', template: 'components/Projects/Choose.html.twig')]
final class ProjectChoice
{
	public const string CSRF_ID = ChooseProjectController::CSRF_ID;

	public function __construct(private readonly QueryBus $queries)
	{
	}

	/**
	 * @return list<ProjectView>
	 */
	public function projects(): array
	{
		return $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects;
	}
}
