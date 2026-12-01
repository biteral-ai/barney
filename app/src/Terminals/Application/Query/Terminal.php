<?php

declare(strict_types=1);

namespace App\Terminals\Application\Query;

/**
 * Terminals, Application read model: one source of output on a work host (today, a project's
 * environment and the last step run in it) as the panel shows it: a tab titled `title`.
 *
 * - `key` names the source and stays the same from one step to the next (`project:<key>`).
 * - `run` tells one step from the next on the same source: a new run opens its tab again, even
 *   one the person closed.
 * - `state` is running, done or failed.
 * - `version` changes whenever `text` does (a hash of it, not its length: the text is the end of
 *   what was printed, so a full one keeps its length while it changes). The panel sends back the
 *   versions it holds and gets the text only of those that changed.
 * - `heardAt` is when it last printed something, to tell the newest output.
 */
final readonly class Terminal
{
	public const string RUNNING = 'running';
	public const string DONE = 'done';
	public const string FAILED = 'failed';

	public function __construct(
		public string $key,
		public string $title,
		public string $run,
		public string $state,
		public \DateTimeImmutable $heardAt,
		public string $text,
		public string $version,
	) {
	}

	/** The key of a project's environment's terminal. */
	public static function keyOfProject(string $project): string
	{
		return 'project:'.$project;
	}

	public static function versionOf(string $text): string
	{
		return hash('xxh3', $text);
	}
}
