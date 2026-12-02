<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles ForgetPrivateFileCommand.
 */
#[AsCommandHandler]
final readonly class ForgetPrivateFileHandler
{
	public function __construct(private EnvironmentStep $step)
	{
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws \InvalidArgumentException no such private file
	 */
	public function __invoke(ForgetPrivateFileCommand $command): void
	{
		$environment = $this->step->environmentOf($command->project);
		$environment->forgetPrivateFile($command->path);
		$this->step->save($environment);
	}
}
