<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Git;

use App\Environments\Application\Port\GitHosting;
use App\Environments\Domain\Environment\HostKey;
use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\SshAddress;

/**
 * Environments, Infrastructure: what GitHub, GitLab and Bitbucket share. Their repositories are
 * reached as `git` on port 22 of their own servers, at `<path>.git`, and their server's key is the
 * one they publish. Each says its servers, the shape of a repository's path, the web addresses
 * that name one, its key and its deploy key page.
 */
abstract readonly class ForgeHosting implements GitHosting
{
	protected const string SEGMENT = '[A-Za-z0-9_][A-Za-z0-9_.-]{0,99}';

	/**
	 * Its servers, the first the one its repositories are kept with.
	 *
	 * @return non-empty-list<string>
	 */
	abstract protected function servers(): array;

	/**
	 * The shape of a repository's path, without `.git` (a regular expression's body).
	 */
	abstract protected function path(): string;

	/**
	 * The web addresses that name a repository: a regular expression whose `path` group is the
	 * repository's path.
	 */
	abstract protected function webAddress(): string;

	/**
	 * The key its servers publish, `type key`, checked against the fingerprint it publishes.
	 */
	abstract protected function key(): string;

	public function serves(string $host): bool
	{
		return \in_array($host, $this->servers(), true);
	}

	public function fromSshAddress(SshAddress $address): Repository
	{
		$path = $this->repositoryPath(ltrim($address->path, '/'));
		if ('git' !== $address->user || SshAddress::DEFAULT_PORT !== $address->port || null === $path) {
			throw new \InvalidArgumentException('A repository on '.$this->servers()[0].' is reached as git@'.$this->servers()[0].':path/to/name.git');
		}

		return $this->repository($path);
	}

	public function fromWebAddress(string $address): ?Repository
	{
		if (1 !== preg_match($this->webAddress(), trim($address), $match)) {
			return null;
		}
		$path = $this->repositoryPath($match['path']);

		return null === $path ? null : $this->repository($path);
	}

	public function publishedKey(): HostKey
	{
		return HostKey::fromString($this->key());
	}

	/**
	 * The repository's path on its forge, without `.git`, as its pages are addressed.
	 */
	protected static function pagePath(Repository $repository): string
	{
		return (string) preg_replace('/\.git$/D', '', $repository->address->path);
	}

	/**
	 * The path, without `.git`, when it has the shape of a repository's here.
	 */
	private function repositoryPath(string $path): ?string
	{
		$path = (string) preg_replace('/\.git$/D', '', $path);

		return 1 === preg_match('~^(?:'.$this->path().')$~D', $path) ? $path : null;
	}

	private function repository(string $path): Repository
	{
		return new Repository($this->kind(), new SshAddress('git', $this->servers()[0], SshAddress::DEFAULT_PORT, $path.'.git'));
	}
}
