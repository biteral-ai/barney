<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: what a command run inside an environment printed (its end, when it
 * printed a lot), and how it ended: by itself with its exit code, at its time limit (`timedOut`),
 * or stopped by whoever followed it (`stopped`); or, for a start command, that it did not end and
 * goes on running (`keptRunning`: a server in the foreground), which is how such a start succeeds.
 */
final readonly class CommandRun
{
	public function __construct(
		public int $exitCode,
		public string $output,
		public bool $timedOut = false,
		public bool $stopped = false,
		public bool $keptRunning = false,
	) {
	}

	public function succeeded(): bool
	{
		return 0 === $this->exitCode && !$this->timedOut && !$this->stopped;
	}
}
