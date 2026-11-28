<?php

declare(strict_types=1);

namespace App\Jobs\Domain\Folder;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Domain: a folder the person groups a project's jobs in.
 *
 * Invariants: it belongs to one project for its whole life; its name is 1 to 80 characters.
 * Removing a folder leaves its jobs where they were, out of any folder (FolderRepository::remove).
 */
class Folder
{
	public const int NAME_MAX = 80;

	private function __construct(
		private FolderId $id,
		private ProjectId $projectId,
		private string $name,
		private \DateTimeImmutable $createdAt,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the name is empty or too long
	 */
	public static function create(FolderId $id, ProjectId $projectId, string $name, \DateTimeImmutable $now): self
	{
		return new self($id, $projectId, self::validName($name), $now);
	}

	/**
	 * @throws \InvalidArgumentException when the name is empty or too long
	 */
	public function rename(string $name): void
	{
		$this->name = self::validName($name);
	}

	private static function validName(string $name): string
	{
		$name = trim($name);
		if ('' === $name || mb_strlen($name) > self::NAME_MAX) {
			throw new \InvalidArgumentException('A folder needs a name of 1 to '.self::NAME_MAX.' characters.');
		}

		return $name;
	}

	public function id(): FolderId
	{
		return $this->id;
	}

	public function projectId(): ProjectId
	{
		return $this->projectId;
	}

	public function name(): string
	{
		return $this->name;
	}

	public function createdAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}
}
