<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: a project's environment, and whether its container runs.
 */
final readonly class EnvironmentView
{
	/**
	 * @param list<string> $packages
	 * @param list<string> $limits
	 */
	public function __construct(
		public string $project,
		public string $host,
		public ?string $provider,
		public string $repository,
		public string $deployKeyPage,
		public array $packages,
		public array $limits,
		public ?string $setupCommand,
		public ?string $startCommand,
		public string $stage,
		public ?string $deployKey,
		public string $container,
		public ?bool $running,
		public ?string $lastFailure,
		public ?\DateTimeImmutable $lastFailureAt,
		public ?string $activity = null,
		public ?\DateTimeImmutable $activityStartedAt = null,
		public string $activityLog = '',
	) {
	}
}
