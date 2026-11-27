<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Domain\Environment\Stage;
use App\Environments\Domain\Environment\StageNotReached;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles CloneRepositoryCommand.
 */
#[AsCommandHandler]
final readonly class CloneRepositoryHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private ProjectContainers $containers,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws StageNotReached
	 * @throws ContainerFailure
	 */
	public function __invoke(CloneRepositoryCommand $command): string
	{
		$environment = $this->step->environmentOf($command->project);
		$environment->requireAtLeast(Stage::Created);
		try {
			$output = $this->containers->cloneOrFetch(EnvironmentSpec::of($environment));
		} catch (ContainerFailure $failure) {
			$environment->failed($failure->getMessage(), $this->clock->now());
			$this->step->save($environment);
			throw $failure;
		}
		$environment->cloned();
		$this->step->save($environment);

		return $output;
	}
}
