<?php

declare(strict_types=1);

namespace App\Runs\Application\Port;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Providers\Application\Query\PreparedTurn;

/**
 * Runs, Application port: runs turns in a project's container.
 *
 * A turn lives in its own folder there: its files (readable, not writable, by the agent), and the
 * journal the program writes its output to. Starting returns at once; the journal is then read
 * from a cursor, so whoever follows the turn can stop and go on later.
 */
interface TurnRunner
{
	/**
	 * The folder inside the container that holds a turn's files.
	 */
	public function folder(string $turnId): string;

	/**
	 * Writes the turn's files and starts the program in the background, as the agent, in the clone,
	 * with the credential in its environment only, in a process group of its own.
	 *
	 * @throws \RuntimeException when the container cannot be reached
	 */
	public function start(EnvironmentTarget $target, string $turnId, TurnFiles $files, PreparedTurn $turn): void;

	/**
	 * The journal from this byte on, `$maxBytes` at most, and the exit code once the program has
	 * ended. The code is read first: when it is there, the journal holds everything the program
	 * printed (up to `$maxBytes` more).
	 *
	 * @throws \RuntimeException when the container cannot be reached
	 */
	public function read(EnvironmentTarget $target, string $turnId, int $from, int $maxBytes): JournalRead;

	/**
	 * The end of what the program wrote on its error output, empty when nothing or unreadable.
	 */
	public function errors(EnvironmentTarget $target, string $turnId): string;

	/**
	 * Stops the program and everything it started, if it still runs. Never throws.
	 */
	public function stop(EnvironmentTarget $target, string $turnId): void;

	/**
	 * Removes the turn's folder.
	 */
	public function clean(EnvironmentTarget $target, string $turnId): void;
}
