<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

use App\Environments\Application\Query\ContainerFiguresQuery;
use App\Environments\Application\Query\ContainerFiguresView;
use App\Environments\Application\Query\EnvironmentSummaries;
use App\Environments\Application\Query\ListEnvironmentsQuery;
use App\Hosts\Application\Query\HostsView;
use App\Hosts\Application\Query\HostView;
use App\Hosts\Application\Query\ListHostsQuery;
use App\Jobs\Application\Query\FolderView;
use App\Jobs\Application\Query\JobListQuery;
use App\Jobs\Application\Query\JobListView;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Runs\Application\Query\EndedTurnView;
use App\Runs\Application\Query\OpenTurnView;
use App\Runs\Application\Query\TurnActivityQuery;
use App\Runs\Application\Query\TurnActivityView;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Time\Clock;
use App\Storage\Application\Query\StorageStatusQuery;
use App\Storage\Application\Query\StorageStatusView;

/**
 * Dashboard, Application: handles DashboardQuery, from the other contexts' own queries only.
 */
#[AsQueryHandler]
final readonly class DashboardHandler
{
	public const int LEDGER_HOURS = 24;

	public function __construct(
		private QueryBus $queries,
		private Clock $clock,
	) {
	}

	public function __invoke(DashboardQuery $query): DashboardView
	{
		$now = $this->clock->now();
		$hourStart = $now->getTimestamp() - $now->getTimestamp() % 3600;
		$since = new \DateTimeImmutable('@'.($hourStart - (self::LEDGER_HOURS - 1) * 3600));
		$projects = $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects;
		$environments = $this->queries->ask(new ListEnvironmentsQuery(), EnvironmentSummaries::class)->byProject;
		$figures = $this->queries->ask(new ContainerFiguresQuery(), ContainerFiguresView::class);
		$current = $figures->current ? $figures->figures : null;
		$activity = $this->queries->ask(new TurnActivityQuery($since), TurnActivityView::class);

		$providers = [];
		foreach ($this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers as $provider) {
			$ended = array_filter($activity->ended, static fn (EndedTurnView $turn): bool => $turn->provider === $provider->key);
			$byHour = array_fill(0, self::LEDGER_HOURS, 0);
			foreach ($ended as $turn) {
				$hour = intdiv($turn->endedAt->getTimestamp() - $since->getTimestamp(), 3600);
				$byHour[min(self::LEDGER_HOURS - 1, max(0, $hour))] += $turn->totalTokens;
			}
			$providers[] = new ProviderPanel(
				$provider->key,
				$provider->name,
				$provider->kind,
				$provider->reportsLimits,
				$provider->reportsLimits ? $provider->weeklyUtilization : null,
				$provider->weeklyResetsAt,
				array_sum($byHour),
				$byHour,
				\count(array_filter($activity->open, static fn (OpenTurnView $turn): bool => $turn->provider === $provider->key && 'running' === $turn->status)),
				$provider->spentThisMonth,
				$provider->spentToday,
			);
		}

		$hosts = array_map(static fn (HostView $host): HostPanel => new HostPanel(
			$host->id,
			$host->key,
			$host->name,
			$current?->hosts[$host->id]->memoryBytes ?? null,
			$current?->hosts[$host->id]->processors ?? null,
			$host->image,
		), $this->queries->ask(new ListHostsQuery(), HostsView::class)->hosts);

		$panels = [];
		foreach ($projects as $project) {
			$environment = $environments[$project->key] ?? null;
			$jobs = $this->queries->ask(new JobListQuery($project->id), JobListView::class);
			$titles = [];
			foreach ([...$jobs->loose, ...$jobs->archived, ...array_merge([], ...array_map(static fn (FolderView $folder): array => $folder->jobs, $jobs->folders))] as $job) {
				$titles[$job->id] = $job->title;
			}
			$open = array_values(array_filter($activity->open, static fn (OpenTurnView $turn): bool => $turn->projectKey === $project->key));
			usort($open, static fn (OpenTurnView $a, OpenTurnView $b): int => ['answer' === $a->purpose ? 0 : 1, $a->queuedAt] <=> ['answer' === $b->purpose ? 0 : 1, $b->queuedAt]);
			$ended = array_values(array_filter($activity->ended, static fn (EndedTurnView $turn): bool => $turn->projectKey === $project->key));
			$panels[] = new ProjectPanel(
				$project->id,
				$project->key,
				$project->name,
				$project->logo,
				$environment?->provider,
				$environment?->host,
				$environment?->stage,
				$environment?->activity,
				$environment?->lastFailure,
				$jobs->waitingForOwner(),
				array_map(static fn (OpenTurnView $turn): TurnPanel => new TurnPanel(
					$turn->id,
					$turn->jobId,
					null === $turn->jobId ? null : ($titles[$turn->jobId] ?? null),
					$turn->provider,
					$turn->purpose,
					$turn->status,
					$turn->action,
					$turn->queuedAt,
					$turn->startedAt,
				), $open),
				array_sum(array_map(static fn (EndedTurnView $turn): int => $turn->totalTokens, $ended)),
				[] === $ended ? null : $ended[\count($ended) - 1]->endedAt,
				$current?->projects[$project->key] ?? null,
			);
		}

		$answers = array_filter($activity->open, static fn (OpenTurnView $turn): bool => 'answer' === $turn->purpose);

		return new DashboardView(
			$now,
			new BarneyPanel(
				\count(array_filter($answers, static fn (OpenTurnView $turn): bool => 'running' === $turn->status)),
				\count(array_filter($answers, static fn (OpenTurnView $turn): bool => 'queued' === $turn->status)),
				\count(array_filter($environments, static fn ($environment): bool => null !== $environment->activity)),
				\count(array_filter($activity->open, static fn (OpenTurnView $turn): bool => 'title' === $turn->purpose)),
				$this->queries->ask(new StorageStatusQuery(), StorageStatusView::class)->connected,
			),
			$providers,
			$hosts,
			$panels,
			null !== $current,
		);
	}
}
