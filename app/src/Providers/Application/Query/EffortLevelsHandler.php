<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Providers, Application: handles EffortLevelsQuery. An unknown provider has no levels.
 */
#[AsQueryHandler]
final readonly class EffortLevelsHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
	) {
	}

	public function __invoke(EffortLevelsQuery $query): EffortLevelsView
	{
		$provider = $this->providers->findByKey($query->provider);
		if (null === $provider) {
			return new EffortLevelsView([], null);
		}
		$program = $this->programs->for($provider->kind());

		return new EffortLevelsView($program->effortLevels(), $program->recommendedEffort());
	}
}
