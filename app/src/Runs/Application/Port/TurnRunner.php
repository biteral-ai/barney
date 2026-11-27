<?php

declare(strict_types=1);

namespace App\Runs\Application\Port;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Providers\Application\Query\PreparedTurn;

/**
 * Runs, Application port: runs one turn in a project's container.
 */
interface TurnRunner
{
	/**
	 * The folder inside the container that holds a turn's files.
	 */
	public function folder(string $turnId): string;

	/**
	 * Writes the turn's files (readable, not writable, by the agent), runs the prepared command
	 * as the agent in the clone with the credential in its environment only, removes the files,
	 * and answers what the program printed.
	 *
	 * @throws \RuntimeException when the container cannot be reached
	 */
	public function run(EnvironmentTarget $target, string $turnId, TurnFiles $files, PreparedTurn $turn, int $timeoutSeconds): string;
}
