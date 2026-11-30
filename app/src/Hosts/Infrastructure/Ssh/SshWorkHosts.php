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

	public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null, #[\SensitiveParameter] array $environment = []): DockerResult
	{
		$alias = $this->files->write($this->trusted($hostId));

		$process = new Process(['docker', '-H', 'ssh://'.$alias, ...$arguments], null, ['DOCKER_CLI_HINTS' => 'false', ...$environment], $input, $timeoutSeconds);
		$process->run(null === $onOutput ? null : static function (string $type, string $chunk) use ($onOutput): void {
			$onOutput($chunk);
		});

		return new DockerResult((int) $process->getExitCode(), $process->getOutput(), $process->getErrorOutput());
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
