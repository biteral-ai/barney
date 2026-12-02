<?php

declare(strict_types=1);

namespace App\Tests\Environments\Infrastructure;

use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Infrastructure\Docker\DockerProjectContainers;
use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\WorkHosts;
use App\Tests\Support\RecordedHosts;
use PHPUnit\Framework\TestCase;

/**
 * Protects what keeps one project from another on a shared host: each container is on a network
 * of its own (one project's agent cannot reach another's services), runs under Sysbox, and holds
 * a bounded number of processes (a runaway one cannot take the host down), and the memory and
 * processors its owner allows it, when they set them.
 */
final class ProjectContainerIsolationTest extends TestCase
{
	public function testEachProjectHasItsOwnNetworkAndABoundOnProcesses(): void
	{
		$host = new class implements WorkHosts {
			/** @var list<list<string>> */
			public array $calls = [];

			public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null, array $environment = [], ?callable $goesOn = null): DockerResult
			{
				$this->calls[] = $arguments;

				return new DockerResult(0, 'ok', '');
			}
		};
		$containers = new DockerProjectContainers($host);

		foreach (['litmind', 'wheeeels'] as $key) {
			$containers->create(new EnvironmentSpec('host-1', $key, 'barney-'.$key, 'barney-project-'.$key, ['docker' => 'barney-'.$key.'-docker', 'work' => 'barney-'.$key.'-work', 'home' => 'barney-'.$key.'-home'], '/work/'.$key, 'git@github.com:o/'.$key.'.git', [], []));
		}

		$runs = array_values(array_filter($host->calls, static fn (array $call): bool => 'run' === $call[0]));
		self::assertCount(2, $runs);
		foreach (['litmind', 'wheeeels'] as $index => $key) {
			$run = $runs[$index];
			self::assertSame('barney-'.$key.'-net', self::after($run, '--network'), $key.' is on a network of its own');
			self::assertSame((string) DockerProjectContainers::PROCESSES, self::after($run, '--pids-limit'));
			self::assertSame(DockerProjectContainers::RUNTIME, self::after($run, '--runtime'));
		}
	}

	public function testTheMemoryAndProcessorsAProjectMayUseAreGivenToItsContainer(): void
	{
		$host = new RecordedHosts(static fn (): DockerResult => new DockerResult(0, 'ok', ''));

		new DockerProjectContainers($host)->create(new EnvironmentSpec('host-1', 'litmind', 'barney-litmind', 'barney-project-litmind', ['docker' => 'd', 'work' => 'w', 'home' => 'h'], '/work/litmind', 'git@github.com:o/litmind.git', [], ['cpus=1.5', 'memlock=-1:-1', 'memory=8g']));

		$run = array_values(array_filter($host->calls, static fn (array $call): bool => 'run' === $call[0]))[0];
		self::assertSame('8g', self::after($run, '--memory'), 'A project cannot take the host\'s whole memory');
		self::assertSame('1.5', self::after($run, '--cpus'));
		self::assertSame('memlock=-1:-1', self::after($run, '--ulimit'));
	}

	/**
	 * @param list<string> $arguments
	 */
	private static function after(array $arguments, string $flag): ?string
	{
		$at = array_search($flag, $arguments, true);

		return false === $at ? null : ($arguments[$at + 1] ?? null);
	}
}
