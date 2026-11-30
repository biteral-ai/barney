<?php

declare(strict_types=1);

namespace App\Dashboard\Presentation\Twig;

use App\Dashboard\Application\Query\FirstStep;
use App\Dashboard\Application\Query\FirstStepsQuery;
use App\Dashboard\Application\Query\FirstStepsView;
use App\Shared\Application\Bus\QueryBus;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Dashboard, Presentation: the dashboard's content while the setup steps show (`<twig:Dashboard:Welcome
 * />`): Barney's mark, a welcome, what the current step asks and its button, the same step the left
 * column has open. Template: templates/components/Dashboard/Welcome.html.twig.
 */
#[AsTwigComponent('Dashboard:Welcome', template: 'components/Dashboard/Welcome.html.twig')]
final class Welcome
{
	private ?FirstStep $step = null;

	public function __construct(
		private readonly QueryBus $queries,
		private readonly FirstStepLinks $links,
	) {
	}

	/** The step that is open, or null once the setup is done. */
	public function step(): ?FirstStep
	{
		if (null === $this->step) {
			foreach ($this->queries->ask(new FirstStepsQuery(), FirstStepsView::class)->steps as $step) {
				if ('current' === $step->state) {
					$this->step = $step;
				}
			}
		}

		return $this->step;
	}

	public function href(FirstStep $step): ?string
	{
		return $this->links->href($step);
	}
}
