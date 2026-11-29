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
use App\Shared\Application\Port\Secrets;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Hosts, Infrastructure: WorkHosts and WorkHostStreams through Docker's own SSH transport
 * (`docker -H ssh://barney-host-<key> ...`).
 *
 * For each host Barney writes, under `var/ssh/` (a private folder):
 * - `keys/<key>`: the private key, decrypted, mode 0600, because ssh reads it from a file;
 * - `keys/<key>.known_hosts`: the one host key the owner trusted;
 * - `hosts/<key>.conf`: the `Host barney-host-<key>` block, read by the system's SSH client through
 *   the `Include` the image puts in /etc/ssh/ssh_config.d/barney.conf.
 * Strict host key checking is on and only the pinned key is known, so a machine answering with
 * another key is refused. One connection per host is shared (ControlMaster) for a minute, so
 * repeated short commands cost about 50 ms each.
 *
 * The files are rewritten from the database whenever they differ, so the database is the only
 * source and the folder can be deleted at any time.
 */
final readonly class SshWorkHosts implements WorkHosts, WorkHostStreams
{
	public function __construct(
		private HostRepository $hosts,
		private Secrets $secrets,
		#[Autowire('%kernel.project_dir%/var/ssh')]
		private string $folder,
	) {
	}

	public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null, #[\SensitiveParameter] array $environment = []): DockerResult
	{
		$alias = $this->prepare($this->trusted($hostId));

		$process = new Process(['docker', '-H', 'ssh://'.$alias, ...$arguments], null, ['DOCKER_CLI_HINTS' => 'false', ...$environment], $input, $timeoutSeconds);
		$process->run(null === $onOutput ? null : static function (string $type, string $chunk) use ($onOutput): void {
			$onOutput($chunk);
		});

		return new DockerResult((int) $process->getExitCode(), $process->getOutput(), $process->getErrorOutput());
	}

	public function open(string $hostId, array $arguments): DockerStream
	{
		$alias = $this->prepare($this->trusted($hostId));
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

	private function prepare(Host $host): string
	{
		$key = $host->key()->value;
		$alias = 'barney-host-'.$key;
		$keys = $this->folder.'/keys';
		$this->directory($this->folder);
		$this->directory($keys);
		$this->directory($this->folder.'/hosts');

		$this->file($keys.'/'.$key, $this->secrets->decrypt($host->encryptedPrivateKey()));
		$this->file($keys.'/'.$key.'.known_hosts', $alias.' '.$host->pinnedHostKey()."\n");
		$this->file($this->folder.'/hosts/'.$key.'.conf', implode("\n", [
			'# Written by Barney from its database (App\Hosts\Infrastructure\Ssh\SshWorkHosts); do not edit.',
			'Host '.$alias,
			"\tHostName ".$host->address(),
			"\tPort ".$host->port(),
			"\tUser ".$host->user(),
			"\tIdentityFile ".$keys.'/'.$key,
			"\tIdentitiesOnly yes",
			"\tUserKnownHostsFile ".$keys.'/'.$key.'.known_hosts',
			"\tGlobalKnownHostsFile /dev/null",
			"\tHostKeyAlias ".$alias,
			"\tStrictHostKeyChecking yes",
			"\tPasswordAuthentication no",
			"\tKbdInteractiveAuthentication no",
			"\tServerAliveInterval 15",
			"\tControlMaster auto",
			"\tControlPath ".$keys.'/%C.sock',
			"\tControlPersist 60",
			'',
		]));

		return $alias;
	}

	private function directory(string $path): void
	{
		if (!is_dir($path) && !mkdir($path, 0o700, true) && !is_dir($path)) {
			throw new \RuntimeException('Could not make '.$path.'.');
		}
		chmod($path, 0o700);
	}

	private function file(string $path, #[\SensitiveParameter] string $content): void
	{
		if (is_file($path) && file_get_contents($path) === $content) {
			return;
		}
		$temporary = $path.'.'.bin2hex(random_bytes(4));
		if (false === file_put_contents($temporary, $content) || !chmod($temporary, 0o600) || !rename($temporary, $path)) {
			@unlink($temporary);
			throw new \RuntimeException('Could not write '.$path.'.');
		}
	}
}
