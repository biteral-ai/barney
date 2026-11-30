<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

use App\Providers\Domain\Provider\CredentialKind;

/**
 * Providers, Application port: how what a program printed for a turn is read: a line per action
 * as it runs, the outcome once it ends, and whether limits come with it.
 */
interface TurnReader
{
	/**
	 * One short line per thing the agent did in this part of a turn's output (whole lines only):
	 * which file it read, what it searched, what it said. For following a turn as it runs, and for
	 * the summary under each answer, which counts lines by their first word, the same whatever the
	 * program: `Read <file>` for a file read, `Grep <pattern>` for a search in files, `Glob
	 * <pattern>` for a search of names or a listing, `Skill <name>` for a skill used; any other
	 * action in the program's own words, and what it said in quotes.
	 *
	 * @return list<string>
	 */
	public function describeProgress(string $lines): array;

	/**
	 * Reads what the program printed for one turn.
	 *
	 * @param string $model the model the turn was started with (as given to turnCommand()), for a
	 *                      program whose output does not name it
	 */
	public function readTurn(string $output, string $model): TurnOutcome;

	/**
	 * Whether a provider paid for with this kind of credential has usage limits over time windows,
	 * reported with its turns (TurnOutcome::$limits): a subscription has them, an API key, paid per
	 * token, has none. The screens show those limits only then, and what was spent otherwise.
	 */
	public function reportsLimits(CredentialKind $kind): bool;
}
