<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Providers, Application: handles ListProvidersQuery.
 */
#[AsQueryHandler]
final readonly class ListProvidersHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private FindProviderHandler $one,
	) {
	}

	public function __invoke(ListProvidersQuery $query): ProvidersView
	{
		$views = [];
		foreach ($this->providers->all() as $provider) {
			$views[] = ($this->one)(new FindProviderQuery($provider->key()));
		}

		return new ProvidersView($views);
	}
}
