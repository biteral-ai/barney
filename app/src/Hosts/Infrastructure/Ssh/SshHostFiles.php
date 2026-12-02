<?php

declare(strict_types=1);

namespace App\Hosts\Infrastructure\Ssh;

use App\Hosts\Application\Port\HostFiles;
use App\Hosts\Domain\Host\Host;
use App\Shared\Application\Port\Secrets;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hosts, Infrastructure: the SSH client's files for a host, under `var/ssh/` (a private folder),
 * rewritten from the database whenever they differ: `keys/<key>` (Barney's private key, decrypted,
 * 0600, because ssh reads it from a file), `keys/<key>.known_hosts` (the one host key the owner
 * trusted) and `hosts/<key>.conf` (the `Host barney-host-<key>` block, read through the `Include`
 * the image puts in /etc/ssh/ssh_config.d/barney.conf). A probe of a host not trusted yet gets its
 * own `barney-probe-<key>` block and `<key>.probe_known_hosts`, so it never goes through the
 * trusted alias. A removed host's files are deleted (forget()).
 */
final readonly class SshHostFiles implements HostFiles
{
	public function __construct(
		private Secrets $secrets,
		#[Autowire('%kernel.project_dir%/var/ssh')]
		private string $folder,
	) {
	}

	/**
	 * Writes the files for one host and answers the alias to give `docker -H ssh://`: the trusted
	 * one (the pinned key, a shared connection), or with `$probe` one of its own knowing only
	 * `$hostKey`, the key the machine just answered with, and no shared connection.
	 */
	public function write(Host $host, bool $probe = false, ?string $hostKey = null): string
	{
		$key = $host->key()->value;
		$alias = ($probe ? 'barney-probe-' : 'barney-host-').$key;
		$keys = $this->folder.'/keys';
		$known = $keys.'/'.$key.($probe ? '.probe_known_hosts' : '.known_hosts');
		$this->directory($this->folder);
		$this->directory($keys);
		$this->directory($this->folder.'/hosts');

		$this->file($keys.'/'.$key, $this->secrets->decrypt($host->encryptedPrivateKey()));
		$this->file($known, $alias.' '.($probe ? $hostKey : $host->pinnedHostKey())."\n");
		$this->file($this->folder.'/hosts/'.$key.($probe ? '.probe' : '').'.conf', implode("\n", [
			'# Written by Barney from its database (App\Hosts\Infrastructure\Ssh\SshWorkHosts); do not edit.',
			'Host '.$alias,
			"\tHostName ".$host->address(),
			"\tPort ".$host->port(),
			"\tUser ".$host->user(),
			"\tIdentityFile ".$keys.'/'.$key,
			"\tIdentitiesOnly yes",
			"\tUserKnownHostsFile ".$known,
			"\tGlobalKnownHostsFile /dev/null",
			"\tHostKeyAlias ".$alias,
			"\tStrictHostKeyChecking yes",
			"\tPasswordAuthentication no",
			"\tKbdInteractiveAuthentication no",
			"\tServerAliveInterval 15",
			// The shared connection's socket stays in this container's own /tmp: Barney's services
			// share the folder of keys, and a connection one of them opened would be cut for the
			// others when it restarts (the sampler does, every hour), mid-build.
			...($probe ? ["\tConnectTimeout 10"] : ["\tConnectTimeout 20", "\tControlMaster auto", "\tControlPath ".sys_get_temp_dir().'/barney-ssh-%C.sock', "\tControlPersist 60"]),
			'',
		]));

		return $alias;
	}

	public function forget(string $hostKey): void
	{
		if (1 !== preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $hostKey)) {
			throw new \InvalidArgumentException('Not a host\'s key.');
		}
		foreach (['/keys/'.$hostKey, '/keys/'.$hostKey.'.known_hosts', '/keys/'.$hostKey.'.probe_known_hosts', '/hosts/'.$hostKey.'.conf', '/hosts/'.$hostKey.'.probe.conf'] as $file) {
			if (is_file($this->folder.$file) && !unlink($this->folder.$file)) {
				throw new \RuntimeException('Could not delete '.$this->folder.$file.'.');
			}
		}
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
