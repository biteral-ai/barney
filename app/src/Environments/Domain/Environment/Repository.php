<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: the git repository an environment clones, by its SSH address.
 *
 * GitHub only for now: the environment's read-only deploy key is added on GitHub, and GitHub's
 * own SSH key is checked against the fingerprint it publishes. Another forge is one more value
 * here and one more pinned fingerprint.
 */
final readonly class Repository implements \Stringable
{
	private function __construct(
		public string $owner,
		public string $name,
	) {
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function fromString(string $address): self
	{
		if (1 !== preg_match('/^git@github\.com:([A-Za-z0-9_.-]{1,100})\/([A-Za-z0-9_.-]{1,100})\.git$/D', trim($address), $match)) {
			throw new \InvalidArgumentException('Give the repository\'s SSH address on GitHub, like git@github.com:owner/name.git');
		}

		return new self($match[1], $match[2]);
	}

	public function sshAddress(): string
	{
		return 'git@github.com:'.$this->owner.'/'.$this->name.'.git';
	}

	/**
	 * The page where a deploy key is added to this repository.
	 */
	public function deployKeyPage(): string
	{
		return 'https://github.com/'.$this->owner.'/'.$this->name.'/settings/keys/new';
	}

	public function __toString(): string
	{
		return $this->sshAddress();
	}
}
