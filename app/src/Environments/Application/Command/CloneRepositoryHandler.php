<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Domain\Environment\StageNotReached;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles CloneRepositoryCommand (EnvironmentSteps::clone).
 */
#[AsCommandHandler]
final readonly class CloneRepositoryHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private EnvironmentSteps $steps,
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
		try {
			return $this->steps->clone($environment);
		} finally {
			$this->step->save($environment);
		}
	}
}
