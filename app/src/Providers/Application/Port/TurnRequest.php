<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application: what one turn asks of an AI program, independent of which program.
 */
final readonly class TurnRequest
{
	/**
	 * @param list<string> $tools      the tools the agent may use in this turn, by the program's names
	 * @param list<string> $pluginDirs folders inside the container, each holding one plugin
	 * @param bool         $light      a small, quick task (naming a job): the program's lightest model
	 * @param string|null  $effort     one of the program's effort levels, or null for its own default
	 */
	public function __construct(
		public string $message,
		public ?string $sessionId = null,
		public array $tools = [],
		public ?string $instructionsFile = null,
		public array $pluginDirs = [],
		public bool $light = false,
		public ?string $effort = null,
	) {
	}
}
