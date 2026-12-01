<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: where git reaches a repository over SSH: the account, the server, its
 * port and the repository's path there, written either way git reads it
 * (`user@server:path/to/repo.git`, or `ssh://user@server:2222/path/to/repo.git`).
 *
 * Invariants:
 * - the account is a unix user name (lowercase, 1 to 32 characters), required;
 * - the server is a host name or an IPv4 address, kept in lowercase; the port is 1 to 65535;
 * - the path is relative to the account's home, absolute (`/srv/git/repo.git`) or in another
 *   account's home (`~git/repo.git`), made of segments of letters, digits, dots, dashes and
 *   underscores that never start with a dot or a dash, 300 characters at most.
 */
final readonly class SshAddress implements \Stringable
{
	public const int DEFAULT_PORT = 22;

	private const string USER = '[a-z_][a-z0-9_.-]{0,31}';
	private const string HOST = '[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*';
	private const string SEGMENT = '[A-Za-z0-9_][A-Za-z0-9_.-]{0,99}';

	/**
	 * @throws \InvalidArgumentException
	 */
	public function __construct(
		public string $user,
		public string $host,
		public int $port,
		public string $path,
	) {
		if (1 !== preg_match('/^'.self::USER.'$/D', $user)) {
			throw new \InvalidArgumentException('"'.$user.'" is not an account name.');
		}
		if (1 !== preg_match('/^'.self::HOST.'$/D', $host) || \strlen($host) > 253 || strtolower($host) !== $host) {
			throw new \InvalidArgumentException('"'.$host.'" is not a server name.');
		}
		if ($port < 1 || $port > 65535) {
			throw new \InvalidArgumentException('A port is 1 to 65535.');
		}
		if (\strlen($path) > 300 || 1 !== preg_match('/^(?:\/|~(?:'.self::USER.')?\/)?'.self::SEGMENT.'(?:\/'.self::SEGMENT.')*$/D', $path)) {
			throw new \InvalidArgumentException('"'.$path.'" is not a repository\'s path.');
		}
	}

	/**
	 * The address in either form git reads, or null when it is not an SSH address at all.
	 *
	 * @throws \InvalidArgumentException an SSH address with a part that is not allowed
	 */
	public static function parse(string $address): ?self
	{
		$address = trim($address);
		if (1 === preg_match('/^ssh:\/\/([^@\/\s]+)@([^:\/\s]+)(?::(\d{1,5}))?\/(\S+)$/D', $address, $match)) {
			// After the server, `~` or `~user` starts a path in a home; anything else is absolute.
			$path = str_starts_with($match[4], '~') ? $match[4] : '/'.$match[4];
			if (str_starts_with($path, '~/')) {
				$path = substr($path, 2);
			}

			return new self($match[1], strtolower($match[2]), '' === $match[3] ? self::DEFAULT_PORT : (int) $match[3], $path);
		}
		if (!str_contains($address, '://') && 1 === preg_match('/^([^@\/\s]+)@([^:\/\s]+):(\S+)$/D', $address, $match)) {
			// `~/` is the account's home, as a path without it.
			return new self($match[1], strtolower($match[2]), self::DEFAULT_PORT, str_starts_with($match[3], '~/') ? substr($match[3], 2) : $match[3]);
		}

		return null;
	}

	/**
	 * The name the server's key is kept under in known_hosts.
	 */
	public function knownHostsName(): string
	{
		return self::DEFAULT_PORT === $this->port ? $this->host : '['.$this->host.']:'.$this->port;
	}

	public function __toString(): string
	{
		if (self::DEFAULT_PORT === $this->port) {
			return $this->user.'@'.$this->host.':'.$this->path;
		}
		$path = match (true) {
			str_starts_with($this->path, '/') => $this->path,
			str_starts_with($this->path, '~') => '/'.$this->path,
			default => '/~/'.$this->path,
		};

		return 'ssh://'.$this->user.'@'.$this->host.':'.$this->port.$path;
	}
}
