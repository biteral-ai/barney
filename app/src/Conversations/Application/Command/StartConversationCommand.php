<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Conversations, Application: a person starts a job by writing to Barney. Answers with the new
 * job's id. Its first turn runs at `effort` on `model`, as PostMessageCommand's.
 */
final readonly class StartConversationCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $projectKey,
		public string $authorName,
		public string $body,
		public ?string $effort = null,
		public ?string $model = null,
	) {
	}
}
