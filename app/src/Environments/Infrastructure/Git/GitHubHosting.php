<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Git;

use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\RepositoryHosting;

/**
 * Environments, Infrastructure: GitHub. A repository is `owner/name`, named by its page
 * (https://github.com/owner/name, any of its pages under it), its HTTPS clone address or
 * git@github.com:owner/name.git. The key is GitHub's ED25519 key, as GitHub publishes it
 * (https://api.github.com/meta, SHA256:+DiY3wvvV6TuJJhbpZisF/zLDA0zPMSvHdkr4UvCOqU). A deploy key
 * is added in the repository's settings.
 */
final readonly class GitHubHosting extends ForgeHosting
{
	public function kind(): RepositoryHosting
	{
		return RepositoryHosting::GitHub;
	}

	public function deployKeyPage(Repository $repository): string
	{
		return 'https://github.com/'.self::pagePath($repository).'/settings/keys/new';
	}

	protected function servers(): array
	{
		return ['github.com'];
	}

	protected function path(): string
	{
		return '[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9_.-]{1,100}';
	}

	protected function webAddress(): string
	{
		return '~^(?:https?://)?(?:www\.)?github\.com/(?<path>[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9_.-]{1,100})(?:/\S*)?$~iD';
	}

	protected function key(): string
	{
		return 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl';
	}
}
