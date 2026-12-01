<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

use App\Environments\Domain\Environment\HostKey;
use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\RepositoryHosting;
use App\Environments\Domain\Environment\SshAddress;

/**
 * Environments, Application port: one place where repositories are kept (GitHub, GitLab,
 * Bitbucket, a server of the owner's own; docs/decisions/2026-12-01-repository-hostings.md). It
 * knows the addresses its repositories go by, the key its server publishes and where a deploy key
 * is added. Every repository is cloned over SSH.
 */
interface GitHosting
{
	public function kind(): RepositoryHosting;

	/**
	 * Whether an SSH address on that server is one of this hosting's.
	 */
	public function serves(string $host): bool;

	/**
	 * The repository an SSH address on this hosting's server names, in the form it is kept.
	 *
	 * @throws \InvalidArgumentException a path that names no repository here
	 */
	public function fromSshAddress(SshAddress $address): Repository;

	/**
	 * The repository a web address names (its page, or its HTTPS clone address), or null when
	 * it is not one of this hosting's.
	 */
	public function fromWebAddress(string $address): ?Repository;

	/**
	 * The key its server publishes, trusted as it is; null when it publishes none and the key read
	 * from the server waits for the owner's word.
	 */
	public function publishedKey(): ?HostKey;

	/**
	 * The page where a deploy key is added to the repository, when the hosting has one.
	 */
	public function deployKeyPage(Repository $repository): ?string;
}
