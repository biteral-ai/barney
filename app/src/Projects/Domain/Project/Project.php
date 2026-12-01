<?php

declare(strict_types=1);

namespace App\Projects\Domain\Project;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Projects, Domain: the aggregate for one project Barney works on.
 *
 * A project is the scope of everything else: jobs, conversations and token counts all belong to
 * one, and the interface shows one at a time. It holds only what identifies it for now; where its
 * code lives (host, path, repository) arrives with the Hosts context.
 *
 * Invariants: the key never changes once the project exists (other places refer to it by key on
 * the command line); the name is not empty. Its logo, when it has one, is a file Barney named in
 * the installation's bucket (Storage's `project-logos` folder).
 */
class Project
{
	private string $key;

	private ?string $logo = null;

	private function __construct(
		private ProjectId $id,
		ProjectKey $key,
		private string $name,
		private \DateTimeImmutable $createdAt,
	) {
		$this->key = $key->value;
	}

	/**
	 * @throws \InvalidArgumentException when the name is empty
	 */
	public static function create(ProjectId $id, ProjectKey $key, string $name, \DateTimeImmutable $now): self
	{
		return new self($id, $key, self::cleanName($name), $now);
	}

	/**
	 * Another name; the key stays (its addresses, its container's name).
	 *
	 * @throws \InvalidArgumentException when the name is empty or longer than 200 characters
	 */
	public function rename(string $name): void
	{
		$this->name = self::cleanName($name);
	}

	public function id(): ProjectId
	{
		return $this->id;
	}

	public function key(): ProjectKey
	{
		return ProjectKey::fromString($this->key);
	}

	public function name(): string
	{
		return $this->name;
	}

	/**
	 * The project's logo is now this file of the bucket's `project-logos` folder (null: none).
	 */
	public function showLogo(?string $file): void
	{
		$this->logo = $file;
	}

	public function logo(): ?string
	{
		return $this->logo;
	}

	public function createdAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	private static function cleanName(string $name): string
	{
		$name = trim($name);
		if ('' === $name) {
			throw new \InvalidArgumentException('A project needs a name.');
		}
		if (mb_strlen($name) > 200) {
			throw new \InvalidArgumentException('A project\'s name is 200 characters at most.');
		}

		return $name;
	}
}
