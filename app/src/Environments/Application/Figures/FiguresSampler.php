<?php

declare(strict_types=1);

namespace App\Environments\Application\Figures;

use App\Environments\Application\Port\ContainerFeeds;
use App\Environments\Application\Port\ContainerReading;
use App\Environments\Application\Port\FiguresStore;
use App\Environments\Application\Port\HostCapacity;
use App\Environments\Application\Port\WatchedContainer;
use App\Environments\Application\Port\WatchedContainers;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: reads what every project's containers use, all the time, and leaves
 * it in the FiguresStore for the pages. Run by `barney:environments:sample` (the `sampler`
 * service), which calls step() a few times a second.
 *
 * It keeps two feeds open per project container: the container as its host sees it (everything
 * inside included), and the containers inside it (its dev services, each on its own). A reading
 * costs no new connection: Docker sends one about every second. Every RELOAD_EVERY seconds it
 * reads which containers exist from the database again, closing the feeds of the ones gone and
 * asking a host it has not heard from yet how much it has. What a feed that ended had said is
 * forgotten, so no figure outlives its feed by more than a step. It saves every SAVE_EVERY
 * seconds, and adds a point to each project's hour of history every HISTORY_EVERY seconds.
 */
final class FiguresSampler
{
	public const int RELOAD_EVERY = 30;
	public const int SAVE_EVERY = 2;
	public const int HISTORY_EVERY = 10;
	public const int HISTORY_POINTS = 360;

	/** @var array<string, WatchedContainer> by project key */
	private array $watched = [];
	/** @var array<string, FeedSlot> by project key */
	private array $outsideFeeds = [];
	/** @var array<string, FeedSlot> by project key */
	private array $insideFeeds = [];
	/** @var array<string, HostCapacity> */
	private array $capacity = [];
	/** @var array<string, ContainerReading> by project key */
	private array $totals = [];
	/** @var array<string, list<ContainerReading>> by project key */
	private array $inside = [];
	/** @var array<string, list<array{int, float, int}>> by project key */
	private array $history = [];
	private ?int $reloadedAt = null;
	private ?int $savedAt = null;
	private ?int $historyAt = null;

	public function __construct(
		private readonly WatchedContainers $containers,
		private readonly ContainerFeeds $feeds,
		private readonly FiguresStore $store,
		private readonly Clock $clock,
	) {
	}

	public function step(): void
	{
		$now = $this->clock->now()->getTimestamp();
		if (null === $this->reloadedAt || $now - $this->reloadedAt >= self::RELOAD_EVERY) {
			$this->reload();
			$this->reloadedAt = $now;
		}
		foreach ($this->watched as $projectKey => $container) {
			$outside = $this->outsideFeeds[$projectKey];
			$readings = $outside->pump($now);
			if (null !== $readings) {
				$total = array_values(array_filter($readings, static fn (ContainerReading $reading): bool => $reading->name === $container->containerName))[0] ?? null;
				if (null === $total) {
					unset($this->totals[$projectKey]);
				} else {
					$this->totals[$projectKey] = $total;
				}
			} elseif (null !== $outside->failure) {
				unset($this->totals[$projectKey]);
			}

			$inside = $this->insideFeeds[$projectKey];
			$readings = $inside->pump($now);
			if (null !== $readings) {
				usort($readings, static fn (ContainerReading $a, ContainerReading $b): int => strcmp($a->name, $b->name));
				$this->inside[$projectKey] = $readings;
			} elseif (null !== $inside->failure) {
				unset($this->inside[$projectKey]);
			}
		}
		if (null === $this->historyAt || $now - $this->historyAt >= self::HISTORY_EVERY) {
			$this->remember($now);
			$this->historyAt = $now;
		}
		if (null === $this->savedAt || $now - $this->savedAt >= self::SAVE_EVERY) {
			$this->store->save($this->figures());
			$this->savedAt = $now;
		}
	}

	/**
	 * Closes every feed; the sampler can step again afterwards and opens them anew.
	 */
	public function stop(): void
	{
		foreach ([...array_values($this->outsideFeeds), ...array_values($this->insideFeeds)] as $slot) {
			$slot->close();
		}
		$this->outsideFeeds = [];
		$this->insideFeeds = [];
		$this->watched = [];
		$this->reloadedAt = null;
	}

	public function figures(): Figures
	{
		$projects = [];
		foreach ($this->watched as $projectKey => $container) {
			$projects[$projectKey] = new ProjectFigures(
				$projectKey,
				$container->hostId,
				$container->containerName,
				$this->totals[$projectKey] ?? null,
				$this->inside[$projectKey] ?? [],
				$this->outsideFeeds[$projectKey]->failure ?? $this->insideFeeds[$projectKey]->failure ?? null,
				$this->history[$projectKey] ?? [],
			);
		}
		$hosts = array_intersect_key($this->capacity, array_flip(array_map(static fn (WatchedContainer $container): string => $container->hostId, $this->watched)));

		return new Figures($this->clock->now(), $hosts, $projects);
	}

	private function reload(): void
	{
		$watched = [];
		foreach ($this->containers->all() as $container) {
			$watched[$container->projectKey] = $container;
		}
		foreach ($this->watched as $projectKey => $before) {
			$after = $watched[$projectKey] ?? null;
			if (null === $after || $after->hostId !== $before->hostId || $after->containerName !== $before->containerName) {
				$this->outsideFeeds[$projectKey]->close();
				$this->insideFeeds[$projectKey]->close();
				unset($this->outsideFeeds[$projectKey], $this->insideFeeds[$projectKey], $this->totals[$projectKey], $this->inside[$projectKey]);
				if (null === $after) {
					unset($this->history[$projectKey]);
				}
			}
		}
		foreach ($watched as $projectKey => $container) {
			$this->outsideFeeds[$projectKey] ??= new FeedSlot(fn () => $this->feeds->container($container->hostId, $container->containerName));
			$this->insideFeeds[$projectKey] ??= new FeedSlot(fn () => $this->feeds->inside($container->hostId, $container->containerName));
			if (!isset($this->capacity[$container->hostId])) {
				try {
					$this->capacity[$container->hostId] = $this->feeds->capacity($container->hostId);
				} catch (\Exception) {
					// Asked again on the next reload; the figures do without it meanwhile.
				}
			}
		}
		$this->watched = $watched;
	}

	private function remember(int $now): void
	{
		foreach ($this->totals as $projectKey => $total) {
			$this->history[$projectKey][] = [$now, round($total->cpuPercent, 1), $total->memoryBytes];
			$this->history[$projectKey] = array_slice($this->history[$projectKey], -self::HISTORY_POINTS);
		}
	}
}
