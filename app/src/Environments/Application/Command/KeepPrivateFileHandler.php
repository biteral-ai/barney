<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Environments\Domain\Environment\PrivateFile;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles KeepPrivateFileCommand. The contents are measured before
 * they are sealed (at most PrivateFile::MAX_BYTES) and reach the environment only sealed.
 */
#[AsCommandHandler]
final readonly class KeepPrivateFileHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private Secrets $secrets,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws \InvalidArgumentException a path that is not one, empty or too large contents, one file too many
	 */
	public function __invoke(KeepPrivateFileCommand $command): void
	{
		if ('' === $command->contents) {
			throw new \InvalidArgumentException('A private file holds something.');
		}
		if (\strlen($command->contents) > PrivateFile::MAX_BYTES) {
			throw new \InvalidArgumentException('A private file holds at most '.intdiv(PrivateFile::MAX_BYTES, 1024).' KB.');
		}
		$environment = $this->step->environmentOf($command->project);
		$environment->keepPrivateFile($command->path, $this->secrets->encrypt($command->contents), $this->clock->now());
		$this->step->save($environment);
	}
}
