<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: what a command run inside an environment printed, and how it ended.
 */
final readonly class CommandRun
{
	public function __construct(
		public int $exitCode,
		public string $output,
	) {
	}

	public function succeeded(): bool
	{
		return 0 === $this->exitCode;
	}
}
