<?php

declare(strict_types=1);

namespace App\Runs\Presentation\Twig;

use App\Providers\Application\Query\ModelsView;
use App\Runs\Application\Query\ModelChoiceQuery;
use App\Shared\Application\Bus\QueryBus;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Runs, Presentation: the model switch in the box where a person writes to Barney, left of the
 * effort switch: one option per model the project's AI program offers (none without a provider).
 */
#[AsTwigComponent('Runs:Model', template: 'components/Runs/Model.html.twig')]
final class Model
{
	public string $projectKey = '';

	public bool $disabled = false;

	public function __construct(private readonly QueryBus $queries)
	{
	}

	public function choice(): ModelsView
	{
		return $this->queries->ask(new ModelChoiceQuery($this->projectKey), ModelsView::class);
	}
}
