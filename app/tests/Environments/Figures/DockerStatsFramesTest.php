<?php

declare(strict_types=1);

namespace App\Tests\Environments\Figures;

use App\Environments\Application\Port\ContainerReading;
use App\Environments\Infrastructure\Docker\DockerStatsFrames;
use PHPUnit\Framework\TestCase;

/**
 * Protects reading `docker stats` as Docker writes it to a pipe: a screen redrawn every second,
 * arriving in pieces that cut frames anywhere.
 */
final class DockerStatsFramesTest extends TestCase
{
	public function testAFrameCountsOnlyOnceItEndedAndTheNewestOneWins(): void
	{
		$frames = new DockerStatsFrames();
		$first = self::frame([self::row('php', '0.50%', '82MiB / 23.08GiB', '39'), self::row('mariadb', '12.25%', '1.5GiB / 23.08GiB', '20')]);
		$second = self::frame([self::row('php', '3.00%', '90MiB / 23.08GiB', '40')]);

		self::assertNull($frames->add(substr($first, 0, 70)), 'half a frame is not a reading');
		$readings = $frames->add(substr($first, 70));
		self::assertNotNull($readings);
		self::assertSame(['php', 'mariadb'], array_map(static fn (ContainerReading $r): string => $r->name, $readings));
		self::assertSame(12.25, $readings[1]->cpuPercent);
		self::assertSame((int) round(1.5 * 1024 ** 3), $readings[1]->memoryBytes);
		self::assertSame((int) round(23.08 * 1024 ** 3), $readings[1]->memoryLimitBytes);
		self::assertSame(20, $readings[1]->processes);

		self::assertNull($frames->add(''), 'nothing new, no reading');
		$readings = $frames->add($first.$second.substr($first, 0, 30));
		self::assertNotNull($readings);
		self::assertCount(1, $readings, 'of two frames that ended, the newer');
		self::assertSame(3.0, $readings[0]->cpuPercent);
	}

	public function testAFrameWithNoContainersIsAnEmptyReading(): void
	{
		self::assertSame([], new DockerStatsFrames()->add(self::frame([])));
	}

	public function testSizesInDockersUnits(): void
	{
		self::assertSame(0, DockerStatsFrames::bytes('0B'));
		self::assertSame(1500, DockerStatsFrames::bytes('1.5kB'));
		self::assertSame(82 * 1024 ** 2, DockerStatsFrames::bytes('82MiB'));
		self::assertSame(2 * 1000 ** 3, DockerStatsFrames::bytes('2GB'));
		self::assertSame(0, DockerStatsFrames::bytes('--'));
	}

	/**
	 * @param list<string> $rows
	 */
	private static function frame(array $rows): string
	{
		return "\e[H".implode('', array_map(static fn (string $row): string => $row."\e[K\n", $rows))."\e[K\n\e[J";
	}

	private static function row(string $name, string $cpu, string $memory, string $processes): string
	{
		return json_encode(['BlockIO' => '0B / 0B', 'CPUPerc' => $cpu, 'Container' => 'abc', 'ID' => 'abc', 'MemPerc' => '1%', 'MemUsage' => $memory, 'Name' => $name, 'NetIO' => '0B / 0B', 'PIDs' => $processes], \JSON_THROW_ON_ERROR);
	}
}
