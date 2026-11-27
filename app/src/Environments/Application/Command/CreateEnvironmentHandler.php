<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\ContainerFailure;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles CreateEnvironmentCommand (EnvironmentSteps::create). A
 * failure is kept on the environment and thrown again for the caller to show.
 */
#[AsCommandHandler]
final readonly class CreateEnvironmentHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private EnvironmentSteps $steps,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws ContainerFailure
	 */
	public function __invoke(CreateEnvironmentCommand $command): string
	{
		$environment = $this->step->environmentOf($command->project);
		try {
			return $this->steps->create($environment);
		} finally {
			$this->step->save($environment);
		}
	}
}
