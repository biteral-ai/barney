<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Command\ProviderNotReady;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Providers, Application: handles ProviderImageQuery.
 */
#[AsQueryHandler]
final readonly class ProviderImageHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(ProviderImageQuery $query): ProviderImageView
	{
		$provider = $this->providers->findByKey($query->key) ?? throw ProviderNotReady::unknown($query->key);

		return new ProviderImageView($this->programs->for($provider->kind())->imageInstructions($provider->version(), $provider->releaseChecksum()), $provider->version());
	}
}
