<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: a provider without its credential, with the kinds of
 * credential its program takes (the first is the one to propose) and whether it reports usage
 * limits at all.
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
		public ?string $model,
		public ?string $credentialKind,
		public array $credentialKinds,
		public bool $reportsLimits,
		public ?float $weeklyUtilization,
		public ?\DateTimeImmutable $weeklyResetsAt,
		public ?float $sessionUtilization,
		public ?\DateTimeImmutable $sessionResetsAt,
		public ?\DateTimeImmutable $limitsReportedAt,
	) {
	}
}
