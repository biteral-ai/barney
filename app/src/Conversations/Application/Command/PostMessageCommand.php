<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Conversations, Application: a person writes on a job. The job passes to Barney, and a turn
 * is queued with the message.
 */
final readonly class PostMessageCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $projectKey,
		public string $jobId,
		public string $authorName,
		public string $body,
	) {
	}
}
