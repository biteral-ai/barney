<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Git;

use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\RepositoryHosting;

/**
 * Environments, Infrastructure: GitLab.com. A project is `group/name`, in as many subgroups as it
 * has (`group/subgroup/name`), named by its page (https://gitlab.com/group/name, its pages under
 * `/-/` included), its HTTPS clone address or git@gitlab.com:group/name.git. The key is
 * GitLab.com's ED25519 key, as GitLab publishes it (docs.gitlab.com, "SSH host keys
 * fingerprints": SHA256:eUXGGm1YGsMAS7vkcx6JOJdOGHPem5gQp4taiCfCLB8). A deploy key is added in
 * the project's Settings, Repository, Deploy keys. A GitLab of one's own is a server of one's own.
 */
final readonly class GitLabHosting extends ForgeHosting
{
	public function kind(): RepositoryHosting
	{
		return RepositoryHosting::GitLab;
	}

	public function deployKeyPage(Repository $repository): string
	{
		return 'https://gitlab.com/'.self::pagePath($repository).'/-/settings/repository#js-deploy-keys-settings';
	}

	protected function servers(): array
	{
		return ['gitlab.com'];
	}

	protected function path(): string
	{
		return '(?:'.self::SEGMENT.'/){1,20}'.self::SEGMENT;
	}

	protected function webAddress(): string
	{
		return '~^(?:https?://)?(?:www\.)?gitlab\.com/(?<path>(?:'.self::SEGMENT.'/){1,20}'.self::SEGMENT.')/?(?:/?-(?:/\S*)?)?$~iD';
	}

	protected function key(): string
	{
		return 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIAfuCHKVTjquxvt6CM6tdG4SLp1Btn/nOeHHE5UOzRdf';
	}
}
