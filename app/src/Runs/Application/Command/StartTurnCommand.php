<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Runs, Application: queue a turn for a job, with the owner's message. It resumes the job's
 * last session, so the agent remembers the conversation. Answers the turn's id.
 */
final readonly class StartTurnCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $projectKey,
		public string $jobId,
		public ?string $jobTitle,
		public string $message,
	) {
	}
}
