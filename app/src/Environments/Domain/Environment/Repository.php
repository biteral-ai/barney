<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: the git repository an environment clones, always over SSH, and where it
 * is kept (docs/decisions/2026-12-01-repository-hostings.md). Which addresses name a repository
 * of GitHub, GitLab, Bitbucket or a server of the owner's own, the key each publishes and where a
 * deploy key is added are the hosting's own class's (GitHostings); this is what is kept.
 */
final readonly class Repository implements \Stringable
{
	public function __construct(
		public RepositoryHosting $hosting,
		public SshAddress $address,
	) {
	}

	/**
	 * As kept: the hosting and the SSH address.
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function stored(string $hosting, string $address): self
	{
		$hosting = RepositoryHosting::tryFrom($hosting) ?? throw new \InvalidArgumentException('Unknown repository hosting.');

		return new self($hosting, SshAddress::parse($address) ?? throw new \InvalidArgumentException('Not an SSH address.'));
	}

	/**
	 * The repository's own name: the last part of its path, without `.git`.
	 */
	public function name(): string
	{
		return (string) preg_replace('/\.git$/D', '', basename($this->address->path));
	}

	public function sshAddress(): string
	{
		return (string) $this->address;
	}

	/**
	 * The known_hosts line that trusts this repository's server with that key.
	 */
	public function knownHostsLine(HostKey $key): string
	{
		return $this->address->knownHostsName().' '.$key;
	}

	public function equals(self $other): bool
	{
		return $this->hosting === $other->hosting && $this->sshAddress() === $other->sshAddress();
	}

	public function __toString(): string
	{
		return $this->sshAddress();
	}
}
