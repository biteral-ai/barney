<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Command\EnvironmentStep;
use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Domain\Environment\Stage;
use App\Environments\Domain\Environment\StageNotReached;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Environments, Application: handles EnvironmentTargetQuery.
 */
#[AsQueryHandler]
final readonly class EnvironmentTargetHandler
{
	public function __construct(private EnvironmentStep $step)
	{
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws StageNotReached
	 */
	public function __invoke(EnvironmentTargetQuery $query): EnvironmentTarget
	{
		$environment = $this->step->environmentOf($query->project);
		$environment->requireAtLeast(Stage::Cloned);

		return new EnvironmentTarget($environment->hostId(), $environment->containerName(), $environment->workingDirectory(), $environment->providerKey(), $environment->isBusy(), $environment->imageOutdated(), $environment->imageOutdated() && EnvironmentSteps::CREATE === $environment->lastFailureStep() ? $environment->lastFailure() : null);
	}
}
