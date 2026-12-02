<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: the last step run in a project's environment and what it
 * printed (its last 20,000 characters, as the environment keeps them).
 *
 * `startedAt` (when the step was asked for) tells one step from the next. `running` is the
 * environment's own idea of busy (asked for, or being done); a step that is not running `failed`
 * when the environment's last failure was recorded at or after it was asked for.
 */
final readonly class EnvironmentOutput
{
	public function __construct(
		public string $project,
		public \DateTimeImmutable $startedAt,
		public ?\DateTimeImmutable $heardAt,
		public bool $running,
		public bool $failed,
		public string $text,
	) {
	}
}
