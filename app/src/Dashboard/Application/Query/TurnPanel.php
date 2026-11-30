<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

/**
 * Dashboard, Application read model: an agent's turn open in a project. `jobTitle` is null while
 * the job waits for one or for a turn of no job; `action` the last thing the agent did.
 */
final readonly class TurnPanel
{
	public function __construct(
		public string $id,
		public ?string $jobId,
		public ?string $jobTitle,
		public string $provider,
		public string $purpose,
		public string $status,
		public ?string $action,
		public \DateTimeImmutable $queuedAt,
		public ?\DateTimeImmutable $startedAt,
	) {
	}
}
