<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: where a project's environment stands, without asking
 * its host (for lists).
 */
final readonly class EnvironmentSummary
{
	public function __construct(
		public string $project,
		public string $stage,
		public ?string $activity,
		public bool $failed,
		public ?string $provider = null,
		public ?string $lastFailure = null,
		public bool $rebuildNeeded = false,
		public ?string $host = null,
		public ?string $lastFailureStep = null,
	) {
	}
}
