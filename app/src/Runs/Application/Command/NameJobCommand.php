<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Runs, Application: asks the project's AI provider, with its lightest model, for a short title for
 * a job, from the job's first message. Queued; the title arrives as TitleSuggested.
 */
final readonly class NameJobCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $projectKey,
		public string $jobId,
		public string $firstMessage,
	) {
	}
}
