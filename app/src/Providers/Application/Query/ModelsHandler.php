<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Providers, Application: handles ModelsQuery. An unknown provider has no models.
 */
#[AsQueryHandler]
final readonly class ModelsHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
	) {
	}

	public function __invoke(ModelsQuery $query): ModelsView
	{
		$provider = $this->providers->findByKey($query->provider);
		if (null === $provider) {
			return new ModelsView([], null);
		}
		$program = $this->programs->for($provider->kind());

		return new ModelsView($program->models(), $program->defaultModel());
	}
}
