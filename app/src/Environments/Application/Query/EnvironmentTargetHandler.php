<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Command\EnvironmentStep;
use App\Environments\Domain\Environment\Stage;
use App\Environments\Domain\Environment\StageNotReached;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles EnvironmentTargetQuery.
 */
#[AsQueryHandler]
final readonly class EnvironmentTargetHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws StageNotReached
	 */
	public function __invoke(EnvironmentTargetQuery $query): EnvironmentTarget
	{
		$environment = $this->step->environmentOf($query->project);
		$environment->requireAtLeast(Stage::Cloned);

		return new EnvironmentTarget($environment->hostId(), $environment->containerName(), $environment->workingDirectory(), $environment->providerKey(), $environment->isBusy($this->clock->now()), $environment->rebuildNeeded(), $environment->lastFailure());
	}
}
