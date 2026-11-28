<?php

declare(strict_types=1);

namespace App\Backups\Application\Query;

/**
 * Backups, Application read model: the plan, how the last backup went, and the backups in the
 * bucket, newest first (empty when no bucket is connected; `listProblem` says why when the bucket
 * could not be read).
 */
final readonly class BackupsView
{
	/**
	 * @param list<array{name: string, moment: \DateTimeImmutable, size: int}> $backups
	 */
	public function __construct(
		public bool $storageConnected,
		public bool $enabled,
		public string $frequency,
		public ?int $keep,
		public bool $hasPassphrase,
		public ?\DateTimeImmutable $lastStartedAt,
		public ?bool $lastSucceeded,
		public ?string $lastReport,
		public array $backups,
		public ?string $listProblem,
	) {
	}
}
