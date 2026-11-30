<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\ModelChoice;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Providers, Application: handles ModelsQuery, by ModelChoice. An unknown provider has no models.
 */
#[AsQueryHandler]
final readonly class ModelsHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private ModelChoice $choice,
	) {
	}

	public function __invoke(ModelsQuery $query): ModelsView
	{
		$provider = $this->providers->findByKey($query->provider);

		return null === $provider ? new ModelsView([], null) : $this->choice->of($provider);
	}
}
