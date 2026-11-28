<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Conversations, Application: deletes a job for good, with its conversation and its turns. Refused
 * while Barney is still working on it.
 */
final readonly class DiscardJobCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $jobId,
	) {
	}
}
