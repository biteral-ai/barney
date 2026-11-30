<?php

declare(strict_types=1);

namespace App\Dashboard\Presentation\Twig;

use App\Dashboard\Application\Query\FirstStepsQuery;
use App\Dashboard\Application\Query\FirstStepsView;
use App\Shared\Application\Bus\QueryBus;
use Twig\Attribute\AsTwigFunction;

/**
 * Dashboard, Presentation: `setup_in_progress()`, true while the setup steps show (no job yet), for
 * a template that keeps a new installation simple (PictureField leaves itself out then, without a
 * bucket).
 */
final readonly class SetupInProgressExtension
{
	public function __construct(private QueryBus $queries)
	{
	}

	#[AsTwigFunction('setup_in_progress')]
	public function inProgress(): bool
	{
		return !$this->queries->ask(new FirstStepsQuery(), FirstStepsView::class)->finished();
	}
}
