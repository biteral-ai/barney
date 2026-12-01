<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Git;

use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\RepositoryHosting;

/**
 * Environments, Infrastructure: Bitbucket Cloud. A repository is `workspace/name`, named by its
 * page (https://bitbucket.org/workspace/name), its HTTPS clone address (which carries the
 * person's name: https://someone@bitbucket.org/workspace/name.git) or
 * git@bitbucket.org:workspace/name.git (ssh.bitbucket.org is the same server). The key is
 * Bitbucket's ED25519 key, as Atlassian publishes it ("Configure SSH and two-step verification",
 * SHA256:ybgmFkzwOSotHTHLJgHO0QN8L0xErw6vd0VhFA9m3SM). A deploy key is a repository's read-only
 * "access key", added in its settings.
 */
final readonly class BitbucketHosting extends ForgeHosting
{
	public function kind(): RepositoryHosting
	{
		return RepositoryHosting::Bitbucket;
	}

	public function deployKeyPage(Repository $repository): string
	{
		return 'https://bitbucket.org/'.self::pagePath($repository).'/admin/access-keys/';
	}

	protected function servers(): array
	{
		return ['bitbucket.org', 'ssh.bitbucket.org'];
	}

	protected function path(): string
	{
		return '[A-Za-z0-9_-]{1,62}/[A-Za-z0-9_.-]{1,100}';
	}

	protected function webAddress(): string
	{
		return '~^(?:https?://)?(?:[^@/\s]+@)?(?:www\.)?bitbucket\.org/(?<path>[A-Za-z0-9_-]{1,62}/[A-Za-z0-9_.-]{1,100})(?:/\S*)?$~iD';
	}

	protected function key(): string
	{
		return 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIIazEu89wgQZ4bqs3d63QSMzYVa0MuJ2e2gKTKqu+UUO';
	}
}
