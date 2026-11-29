<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

/**
 * Runs, Application read model: the last check of a provider: in which project, its status
 * (`none` when it was never checked, else queued, running, finished or failed), the reply or the
 * failure, and the tokens it cost.
 */
final readonly class ProviderCheckView
{
	public function __construct(
		public string $status,
		public ?string $project = null,
		public ?string $reply = null,
		public ?string $failure = null,
		public int $tokens = 0,
	) {
	}

	public function isOpen(): bool
	{
		return \in_array($this->status, ['queued', 'running'], true);
	}
}
