<?php

declare(strict_types=1);

namespace App\Terminals\Presentation\Twig;

use App\Terminals\Application\Query\Terminal;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Terminals, Presentation: the button that shows a project's output in the terminal logs panel
 * (`<twig:Terminals:Show project="..." />`): its tab opened again if it was closed, selected, the
 * panel unfolded (terminal_show_controller.js asks terminals_controller.js). For a project whose
 * environment has printed something; the panel ignores a source it does not hold.
 * Template: templates/components/Terminals/Show.html.twig.
 */
#[AsTwigComponent('Terminals:Show', template: 'components/Terminals/Show.html.twig')]
final class Show
{
	public string $project = '';

	public function key(): string
	{
		return Terminal::keyOfProject($this->project);
	}
}
