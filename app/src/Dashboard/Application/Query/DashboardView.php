<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

/**
 * Dashboard, Application read model: the installation at one moment.
 *
 * `figuresCurrent` is false when the containers' figures are missing or old (the sampler is not
 * running); the projects' `figures` are then null rather than stale. Tokens cover the last
 * DashboardHandler::LEDGER_HOURS hours, counted when each turn ended.
 */
final readonly class DashboardView
{
	/**
	 * @param list<ProviderPanel> $providers
	 * @param list<HostPanel>     $hosts
	 * @param list<ProjectPanel>  $projects
	 */
	public function __construct(
		public \DateTimeImmutable $takenAt,
		public BarneyPanel $barney,
		public array $providers,
		public array $hosts,
		public array $projects,
		public bool $figuresCurrent,
	) {
	}
}
