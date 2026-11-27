<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Command\ProviderNotReady;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Providers, Application: handles DescribeProgressQuery.
 */
#[AsQueryHandler]
final readonly class DescribeProgressHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(DescribeProgressQuery $query): ProgressView
	{
		$provider = $this->providers->findByKey($query->key) ?? throw ProviderNotReady::unknown($query->key);

		return new ProgressView($this->programs->for($provider->kind())->describeProgress($query->lines));
	}
}
