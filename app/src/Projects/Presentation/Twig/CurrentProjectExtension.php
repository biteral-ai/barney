<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Twig;

use App\Projects\Application\Port\CurrentProject;
use App\Projects\Application\Query\ProjectView;
use Twig\Attribute\AsTwigFunction;

/**
 * Projects, Presentation: `current_project()`, the project chosen or null, for a template that
 * draws differently with none chosen (the Sidebar leaves the project's blocks empty).
 */
final readonly class CurrentProjectExtension
{
	public function __construct(private CurrentProject $current)
	{
	}

	#[AsTwigFunction('current_project')]
	public function current(): ?ProjectView
	{
		return $this->current->get();
	}
}
