<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: a provider without its credential.
 */
final readonly class ProviderView
{
	public function __construct(
		public string $key,
		public string $kind,
		public string $version,
		public string $releaseChecksum,
		public ?string $model,
		public ?string $credentialKind,
		public ?float $weeklyUtilization,
		public ?\DateTimeImmutable $weeklyResetsAt,
		public ?float $sessionUtilization,
		public ?\DateTimeImmutable $sessionResetsAt,
		public ?\DateTimeImmutable $limitsReportedAt,
	) {
	}
}
