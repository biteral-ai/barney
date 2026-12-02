<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\CommandRun;

/**
 * Environments, Application: the project's setup, start or stop command did not end well. It
 * carries the run, so why can be looked for in what it printed.
 */
final class CommandFailed extends \RuntimeException
{
	private function __construct(string $message, public readonly CommandRun $run)
	{
		parent::__construct($message);
	}

	public static function of(string $which, CommandRun $run): self
	{
		return new self(match (true) {
			$run->timedOut => 'The '.$which.' command did not end in time.',
			$run->stopped => 'The '.$which.' command was stopped.',
			default => 'The '.$which.' command ended with code '.$run->exitCode.'.',
		}, $run);
	}
}
