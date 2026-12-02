<?php

declare(strict_types=1);

namespace App\Hosts\Infrastructure\Ssh;

use App\Hosts\Application\Command\HostNotReady;
use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\DockerStream;
use App\Hosts\Application\Port\WorkHosts;
use App\Hosts\Application\Port\WorkHostStreams;
use App\Hosts\Domain\Host\Host;
use App\Hosts\Domain\Host\HostId;
use App\Hosts\Domain\Host\HostRepository;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Hosts, Infrastructure: WorkHosts and WorkHostStreams through Docker's own SSH transport
 * (`docker -H ssh://barney-host-<key> ...`).
 *
 * The SSH client's files for each host are SshHostFiles'. Strict host key checking is on and only
 * the pinned key is known, so a machine answering with another key is refused. One connection per
 * host is shared (ControlMaster) for a minute, so repeated short commands cost about 50 ms each.
 * The files are rewritten from the database whenever they differ, so the database is the only
 * source and the folder can be deleted at any time.
 */
final readonly class SshWorkHosts implements WorkHosts, WorkHostStreams
{
	public function __construct(
		private HostRepository $hosts,
		private SshHostFiles $files,
	) {
	}

	public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null, #[\SensitiveParameter] array $environment = [], ?callable $goesOn = null): DockerResult
	{
		$alias = $this->files->write($this->trusted($hostId));

		$process = new Process(['docker', '-H', 'ssh://'.$alias, ...$arguments], null, ['DOCKER_CLI_HINTS' => 'false', ...$environment], $input, $timeoutSeconds);
		// A followed command may print without end: its follower gets everything, and only the end
		// of each stream is kept here, so the worker's memory does not grow with it.
		$output = '';
		$errorOutput = '';
		$follow = null === $onOutput ? null : static function (string $type, string $chunk) use ($onOutput, $process, &$output, &$errorOutput): void {
			if (Process::ERR === $type) {
				$errorOutput = substr($errorOutput.$chunk, -DockerResult::FOLLOWED_BYTES);
			} else {
				$output = substr($output.$chunk, -DockerResult::FOLLOWED_BYTES);
			}
			$process->clearOutput();
			$process->clearErrorOutput();
			$onOutput($chunk);
		};
		$stopped = false;
		try {
			$process->start($follow);
			$asked = microtime(true);
			while (null !== $goesOn && $process->isRunning()) {
				$process->checkTimeout();
				if (microtime(true) - $asked >= 1.0) {
					$asked = microtime(true);
					if (!$goesOn()) {
						$process->stop(2);
						$stopped = true;
						break;
					}
				}
				usleep(100_000);
			}
			$process->wait();
		} catch (ProcessTimedOutException) {
			return new DockerResult(DockerResult::TIMED_OUT, null !== $follow ? $output : $process->getOutput(), trim((null !== $follow ? $errorOutput : $process->getErrorOutput())."\n".self::tookTooLong($timeoutSeconds)), timedOut: true);
		}
		if (null === $follow) {
			return new DockerResult((int) $process->getExitCode(), $process->getOutput(), $process->getErrorOutput(), stopped: $stopped);
		}

		return new DockerResult((int) $process->getExitCode(), $output, $errorOutput, stopped: $stopped);
	}

	private static function tookTooLong(int $seconds): string
	{
		return $seconds < 120 ? 'It did not end within '.$seconds.' seconds.' : 'It did not end within '.intdiv($seconds, 60).' minutes.';
	}

	public function open(string $hostId, array $arguments): DockerStream
	{
		$alias = $this->files->write($this->trusted($hostId));
		$process = new Process(['docker', '-H', 'ssh://'.$alias, ...$arguments], null, ['DOCKER_CLI_HINTS' => 'false'], null, null);
		$process->start();

		return new ProcessDockerStream($process);
	}

	private function trusted(string $hostId): Host
	{
		try {
			$host = $this->hosts->find(HostId::fromString($hostId));
		} catch (\InvalidArgumentException) {
			$host = null;
		}
		if (null === $host) {
			throw HostNotReady::unknown($hostId);
		}
		if (null === $host->pinnedHostKey()) {
			throw HostNotReady::untrusted($host->key()->value);
		}

		return $host;
	}
}
