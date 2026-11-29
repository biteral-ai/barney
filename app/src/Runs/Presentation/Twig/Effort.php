<?php

declare(strict_types=1);

namespace App\Runs\Presentation\Twig;

use App\Providers\Application\Query\EffortLevelsView;
use App\Runs\Application\Query\EffortChoiceQuery;
use App\Shared\Application\Bus\QueryBus;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Runs, Presentation: the effort switch in the box where a person writes to Barney, beside the send
 * button: one option per level the project's AI program accepts (none when it has no such setting).
 */
#[AsTwigComponent('Runs:Effort', template: 'components/Runs/Effort.html.twig')]
final class Effort
{
	public string $projectKey = '';

	public bool $disabled = false;

	public function __construct(private readonly QueryBus $queries)
	{
	}

	public function choice(): EffortLevelsView
	{
		return $this->queries->ask(new EffortChoiceQuery($this->projectKey), EffortLevelsView::class);
	}
}
