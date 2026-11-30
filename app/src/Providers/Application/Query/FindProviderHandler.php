<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Command\ProviderNotReady;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Providers, Application: handles FindProviderQuery.
 */
#[AsQueryHandler]
final readonly class FindProviderHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private ProviderViews $views,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(FindProviderQuery $query): ProviderView
	{
		$provider = $this->providers->findByKey($query->key) ?? throw ProviderNotReady::unknown($query->key);

		return $this->views->of($provider);
	}
}
