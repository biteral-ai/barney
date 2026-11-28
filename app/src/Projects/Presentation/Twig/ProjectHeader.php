<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Twig;

use App\Projects\Application\Port\CurrentProject;
use App\Projects\Application\Query\ProjectView;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Projects, Presentation: the current project at the top of the left column
 * (`<twig:Projects:Header />`): its name, the button that opens the projects manager
 * (`Projects:Manager`), and its menu of the project's own settings.
 * Template: templates/components/Projects/Header.html.twig.
 */
#[AsTwigComponent('Projects:Header', template: 'components/Projects/Header.html.twig')]
final class ProjectHeader
{
	public function __construct(private readonly CurrentProject $current)
	{
	}

	public function current(): ?ProjectView
	{
		return $this->current->get();
	}
}
