<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Jobs, Application: a title suggested for a job from its first message, taken only while the person has not named the job. With no title (naming it failed or could not run), the first words of the message stand in.
 */
final readonly class SuggestTitleCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $jobId,
		public ?string $title,
		public string $firstMessage,
	) {
	}
}
