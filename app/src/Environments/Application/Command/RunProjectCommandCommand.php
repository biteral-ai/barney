<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: run the project's own setup or start command in its environment.
 * Answers the CommandRun. A successful setup makes the environment ready.
 */
final readonly class RunProjectCommandCommand implements Command
{
	public const string SETUP = 'setup';
	public const string START = 'start';
	public const string STOP = 'stop';

	/**
	 * @param self::SETUP|self::START|self::STOP $which
	 * @param (\Closure(string): void)|null      $onOutput receives the output as it arrives (console only)
	 */
	public function __construct(
		public string $project,
		public string $which,
		public ?\Closure $onOutput = null,
	) {
	}
}
