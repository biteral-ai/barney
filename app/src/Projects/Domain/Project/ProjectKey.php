<?php

declare(strict_types=1);

namespace App\Projects\Domain\Project;

/**
 * Projects, Domain: the short name of a project (`litmind`, `wheeeels`), made from its name when it
 * is added in Settings (Shared's KeyFromName) or given on the console.
 *
 * Lowercase letters, digits and dashes, starting with a letter, at most 40 characters, so it is
 * safe in a URL, a command line and a file name. Unique across projects (the repository refuses a
 * second project with the same key).
 */
final readonly class ProjectKey implements \Stringable
{
	private function __construct(public string $value)
	{
	}

	/**
	 * @throws \InvalidArgumentException when the text is not a valid key
	 */
	public static function fromString(string $value): self
	{
		if (1 !== preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $value)) {
			throw new \InvalidArgumentException('A project key is lowercase letters, digits and dashes, starting with a letter, at most 40 characters: '.$value);
		}

		return new self($value);
	}

	public function equals(self $other): bool
	{
		return $other->value === $this->value;
	}

	public function __toString(): string
	{
		return $this->value;
	}
}
