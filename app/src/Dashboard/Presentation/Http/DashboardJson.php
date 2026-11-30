<?php

declare(strict_types=1);

namespace App\Dashboard\Presentation\Http;

use App\Dashboard\Application\Query\DashboardView;
use App\Dashboard\Application\Query\HostPanel;
use App\Dashboard\Application\Query\ProjectPanel;
use App\Dashboard\Application\Query\ProviderPanel;
use App\Dashboard\Application\Query\TurnPanel;
use App\Environments\Application\Port\ContainerReading;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Dashboard, Presentation: the dashboard's picture as the page's script reads it. Times are Unix
 * seconds; `now` is the server's, so elapsed times do not depend on the viewer's clock. Addresses
 * are made here, so the script never builds one.
 */
final readonly class DashboardJson
{
	public function __construct(private UrlGeneratorInterface $urls)
	{
	}

	/**
	 * @return array<string, mixed>
	 */
	public function of(DashboardView $view): array
	{
		return [
			'now' => $view->takenAt->getTimestamp(),
			'figuresCurrent' => $view->figuresCurrent,
			'barney' => [
				'answering' => $view->barney->answering,
				'queued' => $view->barney->queued,
				'building' => $view->barney->building,
				'naming' => $view->barney->naming,
				'bucket' => $view->barney->bucket,
			],
			'providers' => array_map(fn (ProviderPanel $provider): array => [
				'key' => $provider->key,
				'name' => $provider->name,
				'kind' => $provider->kind,
				'reportsLimits' => $provider->reportsLimits,
				'weekly' => $provider->weekly,
				'weeklyResetsAt' => $provider->weeklyResetsAt?->getTimestamp(),
				'tokens' => $provider->tokens,
				'tokensByHour' => $provider->tokensByHour,
				'working' => $provider->working,
				'spent' => ['month' => round($provider->spentThisMonth, 2), 'today' => round($provider->spentToday, 2)],
				'url' => $this->urls->generate('settings_provider', ['key' => $provider->key]),
			], $view->providers),
			'hosts' => array_map(fn (HostPanel $host): array => [
				'id' => $host->id,
				'name' => $host->name,
				'memory' => $host->memoryBytes,
				'processors' => $host->processors,
				'image' => null === $host->image ? null : $this->urls->generate('storage_file', ['folder' => 'host-images', 'name' => $host->image]),
				'url' => $this->urls->generate('settings_host', ['key' => $host->key]),
			], $view->hosts),
			'projects' => array_map(fn (ProjectPanel $project): array => [
				'id' => $project->id,
				'key' => $project->key,
				'name' => $project->name,
				'logo' => null === $project->logo ? null : $this->urls->generate('storage_file', ['folder' => 'project-logos', 'name' => $project->logo]),
				'provider' => $project->provider,
				'host' => $project->host,
				'stage' => $project->stage,
				'building' => $project->building,
				'failure' => null === $project->failure ? null : mb_substr(trim($project->failure), 0, 300),
				'waiting' => $project->waiting,
				'turns' => array_map(static fn (TurnPanel $turn): array => [
					'id' => $turn->id,
					'job' => $turn->jobTitle,
					'provider' => $turn->provider,
					'purpose' => $turn->purpose,
					'status' => $turn->status,
					'action' => null === $turn->action ? null : mb_substr($turn->action, 0, 200),
					'queuedAt' => $turn->queuedAt->getTimestamp(),
					'startedAt' => $turn->startedAt?->getTimestamp(),
				], $project->turns),
				'tokens' => $project->tokens,
				'lastTurnEndedAt' => $project->lastTurnEndedAt?->getTimestamp(),
				'figures' => null === $project->figures ? null : [
					'total' => null === $project->figures->total ? null : self::reading($project->figures->total),
					'containers' => array_map(static fn (ContainerReading $container): array => self::reading($container) + ['recent' => $project->figures->recent[$container->name] ?? []], $project->figures->containers),
					'failure' => $project->figures->failure,
					'history' => $project->figures->history,
				],
			], $view->projects),
		];
	}

	/**
	 * @return array{name: string, cpu: float, memory: int, limit: int, processes: int}
	 */
	private static function reading(ContainerReading $reading): array
	{
		return ['name' => $reading->name, 'cpu' => round($reading->cpuPercent, 1), 'memory' => $reading->memoryBytes, 'limit' => $reading->memoryLimitBytes, 'processes' => $reading->processes];
	}
}
