<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles ListEnvironmentsQuery.
 */
#[AsQueryHandler]
final readonly class ListEnvironmentsHandler
{
	public function __construct(
		private EnvironmentRepository $environments,
		private Clock $clock,
	) {
	}

	public function __invoke(ListEnvironmentsQuery $query): EnvironmentSummaries
	{
		$summaries = [];
		$now = $this->clock->now();
		foreach ($this->environments->all() as $environment) {
			$summaries[$environment->projectKey()] = new EnvironmentSummary($environment->projectKey(), $environment->stage()->value, $environment->isBusy($now) ? $environment->activity() : null, null !== $environment->lastFailure(), $environment->providerKey(), $environment->lastFailure(), $environment->activityLog(), $environment->rebuildNeeded(), $environment->hostId());
		}

		return new EnvironmentSummaries($summaries);
	}
}
