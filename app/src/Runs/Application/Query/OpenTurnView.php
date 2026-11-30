<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

/**
 * Runs, Application read model: a turn queued or running, as the dashboard shows it. `action` is
 * the last thing the agent did, null before it did anything; `jobId` is null for a provider's
 * check; `purpose` is `answer`, `title` (naming a job) or `check`.
 */
final readonly class OpenTurnView
{
	public function __construct(
		public string $id,
		public string $projectId,
		public string $projectKey,
		public ?string $jobId,
		public string $provider,
		public string $purpose,
		public string $status,
		public ?string $action,
		public \DateTimeImmutable $queuedAt,
		public ?\DateTimeImmutable $startedAt,
	) {
	}
}
