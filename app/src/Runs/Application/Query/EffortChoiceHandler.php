<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Environments\Application\Query\EnvironmentTargetQuery;
use App\Providers\Application\Query\EffortLevelsQuery;
use App\Providers\Application\Query\EffortLevelsView;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;

/**
 * Runs, Application: handles EffortChoiceQuery, through the project's environment (Environments)
 * to its provider's program (Providers).
 */
#[AsQueryHandler]
final readonly class EffortChoiceHandler
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(EffortChoiceQuery $query): EffortLevelsView
	{
		try {
			$target = $this->queries->ask(new EnvironmentTargetQuery($query->projectKey), EnvironmentTarget::class);
		} catch (DomainException) {
			return new EffortLevelsView([], null);
		}
		if (null === $target->provider) {
			return new EffortLevelsView([], null);
		}

		return $this->queries->ask(new EffortLevelsQuery($target->provider), EffortLevelsView::class);
	}
}
