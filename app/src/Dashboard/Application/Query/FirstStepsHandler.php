<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

use App\Environments\Application\Query\EnvironmentSummaries;
use App\Environments\Application\Query\ListEnvironmentsQuery;
use App\Hosts\Application\Query\HostsView;
use App\Hosts\Application\Query\ListHostsQuery;
use App\Jobs\Application\Query\JobListQuery;
use App\Jobs\Application\Query\JobListView;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Bus\QueryBus;

/**
 * Dashboard, Application: handles FirstStepsQuery, from the other contexts' own queries only.
 *
 * The least that makes a project work: a work host whose check passed, an AI provider, a
 * project, its environment ready with a provider; then its first job. Each step is done by what
 * exists, whatever order it was made in; the first not done is the current one. Once any job
 * exists there are no steps, so every page after that asks only for the projects and one job list.
 */
#[AsQueryHandler]
final readonly class FirstStepsHandler
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(FirstStepsQuery $query): FirstStepsView
	{
		$projects = $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects;
		foreach ($projects as $project) {
			$jobs = $this->queries->ask(new JobListQuery($project->id), JobListView::class);
			if ([] !== $jobs->loose || [] !== $jobs->archived || [] !== array_filter($jobs->folders, static fn ($folder): bool => [] !== $folder->jobs)) {
				return new FirstStepsView([]);
			}
		}

		$hosts = $this->queries->ask(new ListHostsQuery(), HostsView::class)->hosts;
		$hostDone = [] !== array_filter($hosts, static fn ($host): bool => true === $host->lastCheckOk);
		$failedHost = array_values(array_filter($hosts, static fn ($host): bool => false === $host->lastCheckOk))[0] ?? null;
		$pendingHost = $failedHost ?? $hosts[0] ?? null;
		$providerDone = [] !== $this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers;

		$environments = $this->queries->ask(new ListEnvironmentsQuery(), EnvironmentSummaries::class)->byProject;
		$ready = null;
		$preparing = null;
		foreach ($projects as $project) {
			$environment = $environments[$project->key] ?? null;
			if ('ready' === $environment?->stage && null !== $environment->provider) {
				$ready = $project;
				break;
			}
			$preparing ??= $project;
		}
		$situation = null;
		if (null === $ready && null !== $preparing) {
			$environment = $environments[$preparing->key] ?? null;
			$situation = match (true) {
				null !== $environment?->activity => 'busy',
				true === $environment?->failed => 'failed',
				'ready' === $environment?->stage => 'noProvider',
				default => null,
			};
		}

		$done = ['host' => $hostDone, 'provider' => $providerDone, 'project' => [] !== $projects, 'ready' => null !== $ready, 'job' => false];
		$current = array_search(false, $done, true);
		$steps = [];
		foreach ($done as $name => $isDone) {
			$state = $isDone ? 'done' : ($name === $current ? 'current' : 'todo');
			$steps[] = match ($name) {
				'host' => new FirstStep($name, $state, $hostDone || null === $pendingHost ? null : (null === $failedHost ? 'preparing' : 'failed'), $hostDone ? null : $pendingHost?->key),
				'ready' => new FirstStep($name, $state, $situation, null, ($ready ?? $preparing)?->key),
				'job' => new FirstStep($name, $state, null, null, $ready?->key, $ready?->id),
				default => new FirstStep($name, $state),
			};
		}

		return new FirstStepsView($steps);
	}
}
