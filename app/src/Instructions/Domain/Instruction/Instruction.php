<?php

declare(strict_types=1);

namespace App\Instructions\Domain\Instruction;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Instructions, Domain: the aggregate for one instruction file: a guide, a rule or a skill,
 * written and edited in Barney, for every project (global) or for one.
 *
 * A turn gets the globals, then its project's own, on top of what the repository itself holds
 * (its CLAUDE.md, its .claude/ folder): the owner's requirement that instructions are configured
 * in Barney, globally and per project (2026-11-27).
 *
 * Invariants:
 * - the scope and the kind never change, and the name is unique within scope and kind;
 * - names are lowercase words joined by dashes, so a skill's name is also its folder's name;
 * - a skill has a description (it is how the agent decides to load it); the others do not need one;
 * - the text is not empty and stays under 100 000 characters.
 */
class Instruction
{
	private string $kind;

	private function __construct(
		private InstructionId $id,
		private ?ProjectId $projectId,
		InstructionKind $kind,
		private string $name,
		private ?string $description,
		private string $body,
		private \DateTimeImmutable $updatedAt,
	) {
		$this->kind = $kind->value;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function write(InstructionId $id, ?ProjectId $projectId, InstructionKind $kind, string $name, ?string $description, string $body, \DateTimeImmutable $now): self
	{
		if (1 !== preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $name) || \strlen($name) > 64) {
			throw new \InvalidArgumentException('A name is lowercase words joined by dashes, at most 64 characters.');
		}
		$instruction = new self($id, $projectId, $kind, $name, null, '', $now);
		$instruction->rewrite($description, $body, $now);

		return $instruction;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function rewrite(?string $description, string $body, \DateTimeImmutable $now): void
	{
		$description = null === $description ? null : trim(preg_replace('/\s+/', ' ', $description) ?? '');
		if (InstructionKind::Skill === $this->kind() && (null === $description || '' === $description)) {
			throw new \InvalidArgumentException('A skill needs a description: it is how the agent knows when to use it.');
		}
		if (null !== $description && mb_strlen($description) > 1000) {
			throw new \InvalidArgumentException('A description is at most 1000 characters.');
		}
		$body = trim($body);
		if ('' === $body || mb_strlen($body) > 100000) {
			throw new \InvalidArgumentException('The text must not be empty, and at most 100 000 characters.');
		}
		$this->description = '' === $description ? null : $description;
		$this->body = $body;
		$this->updatedAt = $now;
	}

	public function id(): InstructionId
	{
		return $this->id;
	}

	public function projectId(): ?ProjectId
	{
		return $this->projectId;
	}

	public function kind(): InstructionKind
	{
		return InstructionKind::from($this->kind);
	}

	public function name(): string
	{
		return $this->name;
	}

	public function description(): ?string
	{
		return $this->description;
	}

	public function body(): string
	{
		return $this->body;
	}

	public function updatedAt(): \DateTimeImmutable
	{
		return $this->updatedAt;
	}
}
