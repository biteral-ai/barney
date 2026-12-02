<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Environments, Application: handles ListEnvironmentsQuery.
 */
#[AsQueryHandler]
final readonly class ListEnvironmentsHandler
{
	public function __construct(private EnvironmentRepository $environments)
	{
	}

	public function __invoke(ListEnvironmentsQuery $query): EnvironmentSummaries
	{
		$summaries = [];
		foreach ($this->environments->all() as $environment) {
			$summaries[$environment->projectKey()] = new EnvironmentSummary($environment->projectKey(), $environment->stage()->value, $environment->activity(), null !== $environment->lastFailure(), $environment->providerKey(), $environment->lastFailure(), $environment->rebuildNeeded(), $environment->hostId(), $environment->lastFailureStep());
		}

		return new EnvironmentSummaries($summaries);
	}
}
