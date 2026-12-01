<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: the last step run in a project's environment and what it
 * printed (its last 20,000 characters, as the environment keeps them).
 *
 * `startedAt` tells one step from the next. `running` is the environment's own idea of busy (a
 * step silent for fifteen minutes is not running any more); a step that is not running `failed`
 * when the environment's last failure was recorded at or after it started.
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
