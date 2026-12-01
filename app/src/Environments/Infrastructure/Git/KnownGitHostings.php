<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Git;

use App\Environments\Application\Port\GitHosting;
use App\Environments\Application\Port\GitHostings;
use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\RepositoryHosting;
use App\Environments\Domain\Environment\SshAddress;

/**
 * Environments, Infrastructure: the hostings Barney knows. An SSH address goes to the hosting
 * that runs its server, a server of the owner's own when none does; a web address to the forge
 * it names (a server of one's own is reached over SSH only). A new forge is one more case of
 * RepositoryHosting, one more class and one more line here.
 */
final readonly class KnownGitHostings implements GitHostings
{
	public function __construct(
		private GitHubHosting $gitHub,
		private GitLabHosting $gitLab,
		private BitbucketHosting $bitbucket,
		private OwnServerHosting $ownServer,
	) {
	}

	public function read(string $address): Repository
	{
		$ssh = SshAddress::parse($address);
		$forges = [$this->gitHub, $this->gitLab, $this->bitbucket];
		if (null !== $ssh) {
			foreach ([...$forges, $this->ownServer] as $hosting) {
				if ($hosting->serves($ssh->host)) {
					return $hosting->fromSshAddress($ssh);
				}
			}
		}
		foreach ($forges as $forge) {
			$repository = $forge->fromWebAddress($address);
			if (null !== $repository) {
				return $repository;
			}
		}

		throw new \InvalidArgumentException('Give the repository\'s page on GitHub, GitLab or Bitbucket, or its SSH address (user@server:path/to/name.git).');
	}

	public function for(RepositoryHosting $kind): GitHosting
	{
		return match ($kind) {
			RepositoryHosting::GitHub => $this->gitHub,
			RepositoryHosting::GitLab => $this->gitLab,
			RepositoryHosting::Bitbucket => $this->bitbucket,
			RepositoryHosting::OwnServer => $this->ownServer,
		};
	}
}
