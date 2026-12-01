<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles ListEnvironmentOutputsQuery. An environment that never ran a
 * step is left out.
 */
#[AsQueryHandler]
final readonly class ListEnvironmentOutputsHandler
{
	public function __construct(
		private EnvironmentRepository $environments,
		private Clock $clock,
	) {
	}

	public function __invoke(ListEnvironmentOutputsQuery $query): EnvironmentOutputs
	{
		$now = $this->clock->now();
		$outputs = [];
		foreach ($this->environments->all() as $environment) {
			$startedAt = $environment->activityStartedAt();
			if (null === $startedAt) {
				continue;
			}
			$running = $environment->isBusy($now);
			$failedAt = $environment->lastFailureAt();
			$outputs[] = new EnvironmentOutput(
				$environment->projectKey(),
				$startedAt,
				$environment->activityHeardAt(),
				$running,
				!$running && null !== $failedAt && $failedAt >= $startedAt,
				$environment->activityLog(),
			);
		}

		return new EnvironmentOutputs($outputs);
	}
}
