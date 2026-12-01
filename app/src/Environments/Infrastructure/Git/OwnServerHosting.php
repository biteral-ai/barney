<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Git;

use App\Environments\Application\Port\GitHosting;
use App\Environments\Domain\Environment\HostKey;
use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\RepositoryHosting;
use App\Environments\Domain\Environment\SshAddress;

/**
 * Environments, Infrastructure: a server of the owner's own (a bare repository reached over SSH,
 * a GitLab, Gitea or Forgejo of their own): any SSH address on a server none of the other
 * hostings runs, as it is given. It publishes no key: the key is read from the server in the
 * clone step and trusted once the owner confirms its fingerprint. The deploy key goes where the
 * server keeps the keys of the account named in the address; Barney has no page to link to.
 */
final readonly class OwnServerHosting implements GitHosting
{
	public function kind(): RepositoryHosting
	{
		return RepositoryHosting::OwnServer;
	}

	public function serves(string $host): bool
	{
		return true;
	}

	public function fromSshAddress(SshAddress $address): Repository
	{
		return new Repository(RepositoryHosting::OwnServer, $address);
	}

	public function fromWebAddress(string $address): ?Repository
	{
		return null;
	}

	public function publishedKey(): ?HostKey
	{
		return null;
	}

	public function deployKeyPage(Repository $repository): ?string
	{
		return null;
	}
}
