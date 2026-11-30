<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

/**
 * Dashboard, Application read model: one AI provider. `reportsLimits` says it is paid by a
 * subscription with limits over time windows; `weekly` is then the share of its weekly limit used
 * (0 to 1), null before it reported any. Otherwise `spentThisMonth` and `spentToday` are what its
 * turns cost (UTC, US dollars).
 * `tokensByHour` has one count per hour, oldest first, the last one the hour going on.
 */
final readonly class ProviderPanel
{
	/**
	 * @param list<int> $tokensByHour
	 */
	public function __construct(
		public string $key,
		public string $name,
		public string $kind,
		public bool $reportsLimits,
		public ?float $weekly,
		public ?\DateTimeImmutable $weeklyResetsAt,
		public int $tokens,
		public array $tokensByHour,
		public int $working,
		public float $spentThisMonth = 0.0,
		public float $spentToday = 0.0,
	) {
	}
}
