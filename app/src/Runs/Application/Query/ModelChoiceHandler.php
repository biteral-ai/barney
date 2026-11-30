<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Environments\Application\Query\EnvironmentTargetQuery;
use App\Providers\Application\Query\ModelsQuery;
use App\Providers\Application\Query\ModelsView;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;

/**
 * Runs, Application: handles ModelChoiceQuery, through the project's environment (Environments)
 * to its provider's program (Providers).
 */
#[AsQueryHandler]
final readonly class ModelChoiceHandler
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(ModelChoiceQuery $query): ModelsView
	{
		try {
			$target = $this->queries->ask(new EnvironmentTargetQuery($query->projectKey), EnvironmentTarget::class);
		} catch (DomainException) {
			return new ModelsView([], null);
		}
		if (null === $target->provider) {
			return new ModelsView([], null);
		}

		return $this->queries->ask(new ModelsQuery($target->provider), ModelsView::class);
	}
}
