<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: a provider without its credential, with the kinds of
 * credential its program takes (the first is the one to propose), the name of the model its turns
 * run on when none is chosen, whether it has usage limits over time windows (a subscription; none
 * while no credential is stored), when a turn found its credential refused (expired or revoked;
 * null otherwise), and what its turns cost this month and today (UTC, US dollars),
 * counted since `spendingSince`.
 */
final readonly class ProviderView
{
	/**
	 * @param list<string> $credentialKinds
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
	) {
	}
}
