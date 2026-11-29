<?php

declare(strict_types=1);

namespace App\Tests\Environments\Figures;

use App\Environments\Application\Figures\FeedSlot;
use App\Environments\Application\Figures\Figures;
use App\Environments\Application\Figures\FiguresSampler;
use App\Environments\Application\Port\ContainerFeed;
use App\Environments\Application\Port\ContainerFeeds;
use App\Environments\Application\Port\ContainerReading;
use App\Environments\Application\Port\FiguresStore;
use App\Environments\Application\Port\HostCapacity;
use App\Environments\Application\Port\WatchedContainer;
use App\Environments\Application\Port\WatchedContainers;
use App\Environments\Application\Query\ContainerFiguresHandler;
use App\Environments\Application\Query\ContainerFiguresQuery;
use App\Shared\Domain\Time\Clock;
use PHPUnit\Framework\TestCase;

/**
 * Protects what the dashboard will show of the containers: figures that are current, a container
 * that stopped not shown as still running, a host that fails not asked every second, and a
 * project gone from Barney gone from the figures.
 */
final class FiguresSamplerTest extends TestCase
{
	private StandInFeeds $feeds;
	private StandInWatched $watched;
	private StandInStore $store;
	private SteppedClock $clock;
	private FiguresSampler $sampler;

	protected function setUp(): void
	{
		$this->feeds = new StandInFeeds();
		$this->watched = new StandInWatched([new WatchedContainer('litmind', 'host-1', 'barney-litmind')]);
		$this->store = new StandInStore();
		$this->clock = new SteppedClock();
		$this->sampler = new FiguresSampler($this->watched, $this->feeds, $this->store, $this->clock);
	}

	public function testTheProjectsTotalComesFromItsHostAndItsServicesFromInsideIt(): void
	{
		$this->sampler->step();
		$this->feeds->say('outside barney-litmind', [new ContainerReading('barney-litmind', 40.0, 900, 2000, 300)]);
		$this->feeds->say('inside barney-litmind', [new ContainerReading('php', 30.0, 600, 2000, 40), new ContainerReading('mariadb', 5.0, 200, 2000, 20)]);
		$this->clock->pass(2);
		$this->sampler->step();

		$project = $this->store->saved()->projects['litmind'];
		self::assertSame(40.0, $project->total?->cpuPercent);
		self::assertSame(['mariadb', 'php'], array_map(static fn (ContainerReading $r): string => $r->name, $project->containers));
		self::assertNull($project->failure);
		self::assertEquals(new HostCapacity(4096, 8), $this->store->saved()->hosts['host-1']);
	}

	public function testAFeedThatEndsIsForgottenAtOnceAndOpenedAgainLessAndLessOften(): void
	{
		$this->sampler->step();
		$this->feeds->say('inside barney-litmind', [new ContainerReading('php', 30.0, 600, 2000, 40)]);
		$this->clock->pass(2);
		$this->sampler->step();
		self::assertCount(1, $this->store->saved()->projects['litmind']->containers);

		$this->feeds->end('inside barney-litmind', 'Error response from daemon: container is not running');
		$this->clock->pass(2);
		$this->sampler->step();
		$project = $this->store->saved()->projects['litmind'];
		self::assertSame([], $project->containers, 'what an ended feed said is not shown');
		self::assertSame('Error response from daemon: container is not running', $project->failure);
		self::assertSame(1, $this->feeds->opened['inside barney-litmind']);

		$this->feeds->failing['inside barney-litmind'] = true;
		$this->clock->pass(FeedSlot::FIRST_WAIT - 1);
		$this->sampler->step();
		self::assertSame(1, $this->feeds->opened['inside barney-litmind'], 'not before the wait');
		$this->clock->pass(1);
		$this->sampler->step();
		self::assertSame(2, $this->feeds->opened['inside barney-litmind'], 'after the wait');
		$this->clock->pass(2 * FeedSlot::FIRST_WAIT - 1);
		$this->sampler->step();
		self::assertSame(2, $this->feeds->opened['inside barney-litmind'], 'a second failure waits twice as long');
		$this->clock->pass(1);
		$this->sampler->step();
		self::assertSame(3, $this->feeds->opened['inside barney-litmind']);
	}

	public function testAFeedThatFallsSilentIsOpenedAgain(): void
	{
		$this->sampler->step();
		$this->clock->pass(FeedSlot::SILENT_AFTER);
		$this->sampler->step();

		self::assertSame(1, $this->feeds->closed['outside barney-litmind'] ?? 0);
		self::assertNotNull($this->store->saved()->projects['litmind']->failure);
	}

	public function testAProjectGoneFromBarneyIsGoneFromTheFiguresAndItsFeedsClosed(): void
	{
		$this->sampler->step();
		$this->watched->containers = [];
		$this->clock->pass(FiguresSampler::RELOAD_EVERY);
		$this->sampler->step();

		self::assertSame([], $this->store->saved()->projects);
		self::assertSame([], $this->store->saved()->hosts);
		self::assertSame(1, $this->feeds->closed['outside barney-litmind'] ?? 0);
		self::assertSame(1, $this->feeds->closed['inside barney-litmind'] ?? 0);
	}

	public function testTheHistoryKeepsAPointEveryTenSecondsForAnHour(): void
	{
		$this->sampler->step();
		for ($second = 0; $second < 2 * FiguresSampler::HISTORY_POINTS * FiguresSampler::HISTORY_EVERY; $second += 2) {
			$this->feeds->say('outside barney-litmind', [new ContainerReading('barney-litmind', 1.0, $second, 2000, 1)]);
			$this->feeds->say('inside barney-litmind', []);
			$this->clock->pass(2);
			$this->sampler->step();
		}

		$history = $this->store->saved()->projects['litmind']->history;
		self::assertCount(FiguresSampler::HISTORY_POINTS, $history);
		self::assertSame(FiguresSampler::HISTORY_EVERY, $history[1][0] - $history[0][0]);
	}

	public function testOldFiguresSayTheSamplerHasStopped(): void
	{
		$this->sampler->step();
		$handler = new ContainerFiguresHandler($this->store, $this->clock);

		self::assertTrue($handler(new ContainerFiguresQuery())->current);
		$this->clock->pass(ContainerFiguresHandler::CURRENT_FOR + 1);
		self::assertFalse($handler(new ContainerFiguresQuery())->current);
		self::assertNull(new ContainerFiguresHandler(new StandInStore(), $this->clock)(new ContainerFiguresQuery())->figures);
	}
}

final class SteppedClock implements Clock
{
	private \DateTimeImmutable $now;

	public function __construct()
	{
		$this->now = new \DateTimeImmutable('2026-11-29 12:00:00', new \DateTimeZone('UTC'));
	}

	public function now(): \DateTimeImmutable
	{
		return $this->now;
	}

	public function pass(int $seconds): void
	{
		$this->now = $this->now->modify('+'.$seconds.' seconds');
	}
}

final class StandInWatched implements WatchedContainers
{
	/**
	 * @param list<WatchedContainer> $containers
	 */
	public function __construct(public array $containers)
	{
	}

	public function all(): array
	{
		return $this->containers;
	}
}

final class StandInStore implements FiguresStore
{
	private ?Figures $figures = null;

	public function save(Figures $figures): void
	{
		$copy = json_decode(json_encode($figures->toArray(), \JSON_THROW_ON_ERROR), true, 16, \JSON_THROW_ON_ERROR);
		$this->figures = Figures::fromArray(is_array($copy) ? $copy : []);
	}

	public function latest(): ?Figures
	{
		return $this->figures;
	}

	public function saved(): Figures
	{
		return $this->figures ?? throw new \LogicException('Nothing saved.');
	}
}

final class StandInFeeds implements ContainerFeeds
{
	/** @var array<string, StandInFeed> */
	public array $feeds = [];
	/** @var array<string, int> */
	public array $opened = [];
	/** @var array<string, int> */
	public array $closed = [];
	/** @var array<string, bool> */
	public array $failing = [];

	public function container(string $hostId, string $containerName): ContainerFeed
	{
		return $this->open('outside '.$containerName);
	}

	public function inside(string $hostId, string $containerName): ContainerFeed
	{
		return $this->open('inside '.$containerName);
	}

	public function capacity(string $hostId): HostCapacity
	{
		return new HostCapacity(4096, 8);
	}

	/**
	 * @param list<ContainerReading> $readings
	 */
	public function say(string $feed, array $readings): void
	{
		$this->feeds[$feed]->next = $readings;
	}

	public function end(string $feed, string $why): void
	{
		$this->feeds[$feed]->open = false;
		$this->feeds[$feed]->why = $why;
	}

	private function open(string $name): ContainerFeed
	{
		$this->opened[$name] = ($this->opened[$name] ?? 0) + 1;
		if ($this->failing[$name] ?? false) {
			throw new \RuntimeException('The host does not answer.');
		}

		return $this->feeds[$name] = new StandInFeed(function () use ($name): void {
			$this->closed[$name] = ($this->closed[$name] ?? 0) + 1;
		});
	}
}

final class StandInFeed implements ContainerFeed
{
	/** @var list<ContainerReading>|null */
	public ?array $next = null;
	public bool $open = true;
	public string $why = '';

	public function __construct(private readonly \Closure $onClose)
	{
	}

	public function readings(): ?array
	{
		[$readings, $this->next] = [$this->next, null];

		return $readings;
	}

	public function isOpen(): bool
	{
		return $this->open;
	}

	public function failure(): string
	{
		return $this->why;
	}

	public function close(): void
	{
		if ($this->open) {
			$this->open = false;
			($this->onClose)();
		}
	}
}
