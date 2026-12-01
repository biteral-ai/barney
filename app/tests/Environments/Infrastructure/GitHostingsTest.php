<?php

declare(strict_types=1);

namespace App\Tests\Environments\Infrastructure;

use App\Environments\Domain\Environment\RepositoryHosting;
use App\Environments\Infrastructure\Git\BitbucketHosting;
use App\Environments\Infrastructure\Git\GitHubHosting;
use App\Environments\Infrastructure\Git\GitLabHosting;
use App\Environments\Infrastructure\Git\KnownGitHostings;
use App\Environments\Infrastructure\Git\OwnServerHosting;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Protects reading the address the owner gives for a repository
 * (docs/decisions/2026-12-01-repository-hostings.md): every form a forge's repository goes by
 * names the same repository, kept as the SSH address it is cloned with; any other SSH address is a
 * server of the owner's own; anything that could carry an option, another path or a web address on
 * another server is refused; each forge's key is the one it publishes.
 */
final class GitHostingsTest extends TestCase
{
	/**
	 * @return iterable<string, array{string, RepositoryHosting, string}>
	 */
	public static function addresses(): iterable
	{
		yield 'GitHub page' => ['https://github.com/litmind/litmind-web', RepositoryHosting::GitHub, 'git@github.com:litmind/litmind-web.git'];
		yield 'GitHub page, slash' => ['https://github.com/litmind/litmind-web/', RepositoryHosting::GitHub, 'git@github.com:litmind/litmind-web.git'];
		yield 'GitHub page under it' => ['https://github.com/litmind/litmind-web/tree/main/app', RepositoryHosting::GitHub, 'git@github.com:litmind/litmind-web.git'];
		yield 'GitHub HTTPS clone' => ['https://github.com/litmind/litmind-web.git', RepositoryHosting::GitHub, 'git@github.com:litmind/litmind-web.git'];
		yield 'GitHub without scheme' => ['github.com/litmind/litmind-web', RepositoryHosting::GitHub, 'git@github.com:litmind/litmind-web.git'];
		yield 'GitHub SSH' => ['git@github.com:litmind/litmind-web.git', RepositoryHosting::GitHub, 'git@github.com:litmind/litmind-web.git'];
		yield 'GitHub SSH without .git' => ['git@github.com:litmind/litmind-web', RepositoryHosting::GitHub, 'git@github.com:litmind/litmind-web.git'];
		yield 'GitHub ssh://' => ['ssh://git@github.com/litmind/litmind-web.git', RepositoryHosting::GitHub, 'git@github.com:litmind/litmind-web.git'];
		yield 'GitLab subgroups' => ['https://gitlab.com/tincat/tools/barney', RepositoryHosting::GitLab, 'git@gitlab.com:tincat/tools/barney.git'];
		yield 'GitLab page under -' => ['https://gitlab.com/tincat/barney/-/tree/main', RepositoryHosting::GitLab, 'git@gitlab.com:tincat/barney.git'];
		yield 'GitLab SSH' => ['git@gitlab.com:tincat/barney.git', RepositoryHosting::GitLab, 'git@gitlab.com:tincat/barney.git'];
		yield 'Bitbucket page' => ['https://bitbucket.org/tincat/barney', RepositoryHosting::Bitbucket, 'git@bitbucket.org:tincat/barney.git'];
		yield 'Bitbucket HTTPS clone, with a name' => ['https://someone@bitbucket.org/tincat/barney.git', RepositoryHosting::Bitbucket, 'git@bitbucket.org:tincat/barney.git'];
		yield 'Bitbucket ssh server' => ['git@ssh.bitbucket.org:tincat/barney.git', RepositoryHosting::Bitbucket, 'git@bitbucket.org:tincat/barney.git'];
		yield 'own server, home' => ['git@git.example.com:barney.git', RepositoryHosting::OwnServer, 'git@git.example.com:barney.git'];
		yield 'own server, ~/' => ['git@git.example.com:~/barney.git', RepositoryHosting::OwnServer, 'git@git.example.com:barney.git'];
		yield 'own server, absolute' => ['loren@192.0.2.7:/srv/git/barney.git', RepositoryHosting::OwnServer, 'loren@192.0.2.7:/srv/git/barney.git'];
		yield 'own server, port' => ['ssh://git@Git.Example.com:2222/srv/git/barney.git', RepositoryHosting::OwnServer, 'ssh://git@git.example.com:2222/srv/git/barney.git'];
		yield 'own server, port, home' => ['ssh://git@git.example.com:2222/~/barney.git', RepositoryHosting::OwnServer, 'ssh://git@git.example.com:2222/~/barney.git'];
		yield 'own server, another home' => ['ssh://git@git.example.com/~repos/barney.git', RepositoryHosting::OwnServer, 'git@git.example.com:~repos/barney.git'];
		yield 'own GitLab' => ['git@gitlab.example.com:team/barney.git', RepositoryHosting::OwnServer, 'git@gitlab.example.com:team/barney.git'];
	}

	#[DataProvider('addresses')]
	public function testEveryFormNamesTheRepositoryItsHostingKeeps(string $given, RepositoryHosting $hosting, string $kept): void
	{
		$repository = self::hostings()->read($given);

		self::assertSame($hosting, $repository->hosting);
		self::assertSame($kept, $repository->sshAddress());
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function refused(): iterable
	{
		yield 'an option after it' => ['git@github.com:litmind/litmind-web.git --upload-pack=touch /tmp/x'];
		yield 'an option as the server' => ['ssh://-oProxyCommand=touch@x/repo.git'];
		yield 'an option as the account' => ['-oProxyCommand=x@server:repo.git'];
		yield 'a path that climbs' => ['git@git.example.com:../etc/passwd'];
		yield 'a path segment that is an option' => ['git@git.example.com:-x/repo.git'];
		yield 'a web address of another server' => ['https://git.example.com/team/barney'];
		yield 'only an owner on GitHub' => ['https://github.com/litmind'];
		yield 'another account on GitHub' => ['someone@github.com:litmind/litmind-web.git'];
		yield 'another port on GitHub' => ['ssh://git@github.com:2222/litmind/litmind-web.git'];
		yield 'a GitHub page on a lookalike server' => ['https://github.com.example.com/litmind/litmind-web'];
		yield 'no account' => ['ssh://git.example.com/srv/git/barney.git'];
		yield 'a new line' => ["git@github.com:litmind/litmind-web.git\nmore"];
	}

	#[DataProvider('refused')]
	public function testAnAddressThatCouldCarryAnythingElseIsRefused(string $given): void
	{
		$this->expectException(\InvalidArgumentException::class);
		self::hostings()->read($given);
	}

	public function testEachForgesKeyIsTheOneItPublishesAndAServerOfOnesOwnHasNone(): void
	{
		$hostings = self::hostings();

		self::assertSame('SHA256:+DiY3wvvV6TuJJhbpZisF/zLDA0zPMSvHdkr4UvCOqU', $hostings->for(RepositoryHosting::GitHub)->publishedKey()?->fingerprint());
		self::assertSame('SHA256:eUXGGm1YGsMAS7vkcx6JOJdOGHPem5gQp4taiCfCLB8', $hostings->for(RepositoryHosting::GitLab)->publishedKey()?->fingerprint());
		self::assertSame('SHA256:ybgmFkzwOSotHTHLJgHO0QN8L0xErw6vd0VhFA9m3SM', $hostings->for(RepositoryHosting::Bitbucket)->publishedKey()?->fingerprint());
		self::assertNull($hostings->for(RepositoryHosting::OwnServer)->publishedKey());
	}

	public function testEachForgeLinksToWhereItsDeployKeysAreAdded(): void
	{
		$hostings = self::hostings();
		$page = static fn (string $address): ?string => $hostings->for($hostings->read($address)->hosting)->deployKeyPage($hostings->read($address));

		self::assertSame('https://github.com/litmind/litmind-web/settings/keys/new', $page('https://github.com/litmind/litmind-web'));
		self::assertSame('https://gitlab.com/tincat/tools/barney/-/settings/repository#js-deploy-keys-settings', $page('git@gitlab.com:tincat/tools/barney.git'));
		self::assertSame('https://bitbucket.org/tincat/barney/admin/access-keys/', $page('https://bitbucket.org/tincat/barney'));
		self::assertNull($page('git@git.example.com:barney.git'));
	}

	private static function hostings(): KnownGitHostings
	{
		return new KnownGitHostings(new GitHubHosting(), new GitLabHosting(), new BitbucketHosting(), new OwnServerHosting());
	}
}
