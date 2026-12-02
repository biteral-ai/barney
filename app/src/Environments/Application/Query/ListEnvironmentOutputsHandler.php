<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Environments, Application: handles ListEnvironmentOutputsQuery. An environment that never ran a
 * step is left out.
 */
#[AsQueryHandler]
final readonly class ListEnvironmentOutputsHandler
{
	public function __construct(private EnvironmentRepository $environments)
	{
	}

	public function __invoke(ListEnvironmentOutputsQuery $query): EnvironmentOutputs
	{
		$outputs = [];
		foreach ($this->environments->all() as $environment) {
			$startedAt = $environment->activityAskedAt();
			if (null === $startedAt) {
				continue;
			}
			$running = $environment->isBusy();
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
