<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: a provider without its credential, with the kinds of
 * credential its program takes (the first is the one to propose), the name of the model its turns
 * run on when none is chosen, whether it has usage limits over time windows (a subscription; none
 * while no credential is stored), when a turn found its credential refused (expired or revoked;
 * null otherwise), what its turns cost this month and today (UTC, US dollars),
 * counted since `spendingSince`, and its credential's check: under way since `checkingSince`, why
 * the last one could not tell (`checkProblem`), and the models it listed at `modelsListedAt`
 * (empty before any listing).
 */
final readonly class ProviderView
{
	/**
	 * @param list<string>    $credentialKinds
	 * @param list<ModelView> $models
	 */
	public function __construct(
		public string $key,
		public string $name,
		public string $kind,
		public string $version,
		public string $releaseChecksum,
		public string $defaultModel,
		public ?string $credentialKind,
		public array $credentialKinds,
		public bool $reportsLimits,
		public ?float $weeklyUtilization,
		public ?\DateTimeImmutable $weeklyResetsAt,
		public ?float $sessionUtilization,
		public ?\DateTimeImmutable $sessionResetsAt,
		public ?\DateTimeImmutable $limitsReportedAt,
		public float $spentThisMonth = 0.0,
		public float $spentToday = 0.0,
		public ?\DateTimeImmutable $spendingSince = null,
		public ?\DateTimeImmutable $credentialRefusedAt = null,
		public array $models = [],
		public ?\DateTimeImmutable $modelsListedAt = null,
		public ?\DateTimeImmutable $checkingSince = null,
		public ?string $checkProblem = null,
	) {
	}
}
