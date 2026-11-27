<?php

declare(strict_types=1);

namespace App\Runs\Domain\Turn;

/**
 * Runs, Domain: where a turn is: waiting for the worker, running in the project's container, or
 * ended (finished with a reply, or failed).
 */
enum TurnStatus: string
{
	case Queued = 'queued';
	case Running = 'running';
	case Finished = 'finished';
	case Failed = 'failed';

	public function isOpen(): bool
	{
		return self::Queued === $this || self::Running === $this;
	}
}
