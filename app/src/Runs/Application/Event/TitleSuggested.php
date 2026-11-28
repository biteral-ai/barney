<?php

declare(strict_types=1);

namespace App\Runs\Application\Event;

use App\Shared\Application\Bus\DomainEvent;

/**
 * Runs, Application: naming a job from its first message ended (NameJobWorkHandler). `title` is
 * null when it failed; the first message is there for whoever stands a title in.
 */
final readonly class TitleSuggested implements DomainEvent
{
	public function __construct(
		public string $projectId,
		public string $jobId,
		public ?string $title,
		public string $firstMessage,
	) {
	}
}
