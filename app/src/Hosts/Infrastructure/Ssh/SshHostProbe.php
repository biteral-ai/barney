<?php

declare(strict_types=1);

namespace App\Hosts\Infrastructure\Ssh;

use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\HostProbe;
use App\Hosts\Domain\Host\Host;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Hosts, Infrastructure: HostProbe through Docker's own SSH transport, with the probe's own SSH
 * block (SshHostFiles): only the key the machine just answered with is known, no shared connection.
 */
final readonly class SshHostProbe implements HostProbe
{
	public function __construct(private SshHostFiles $files)
	{
	}

	public function probe(Host $host, string $hostKey, array $arguments, int $timeoutSeconds): DockerResult
	{
		$alias = $this->files->write($host, probe: true, hostKey: $hostKey);
		$process = new Process(['docker', '-H', 'ssh://'.$alias, ...$arguments], null, ['DOCKER_CLI_HINTS' => 'false'], null, $timeoutSeconds);
		try {
			$process->run();
		} catch (ProcessTimedOutException) {
			return new DockerResult(124, '', 'No answer in '.$timeoutSeconds.' seconds.');
		}

		return new DockerResult((int) $process->getExitCode(), $process->getOutput(), $process->getErrorOutput());
	}
}
