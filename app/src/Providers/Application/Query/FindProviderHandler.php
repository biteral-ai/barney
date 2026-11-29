<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Command\ProviderNotReady;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\CredentialKind;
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
		private AgentPrograms $programs,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(FindProviderQuery $query): ProviderView
	{
		$provider = $this->providers->findByKey($query->key) ?? throw ProviderNotReady::unknown($query->key);
		$program = $this->programs->for($provider->kind());

		return new ProviderView(
			$provider->key(),
			$provider->name(),
			$provider->kind()->value,
			$provider->version(),
			$provider->releaseChecksum(),
			$provider->model(),
			$provider->credentialKind()?->value,
			array_map(static fn (CredentialKind $kind): string => $kind->value, $program->credentialKinds()),
			$program->reportsLimits(),
			$provider->weeklyUtilization(),
			$provider->weeklyResetsAt(),
			$provider->sessionUtilization(),
			$provider->sessionResetsAt(),
			$provider->limitsReportedAt(),
		);
	}
}
