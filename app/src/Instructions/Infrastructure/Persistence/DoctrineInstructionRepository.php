<?php

declare(strict_types=1);

namespace App\Instructions\Infrastructure\Persistence;

use App\Instructions\Domain\Instruction\Instruction;
use App\Instructions\Domain\Instruction\InstructionKind;
use App\Instructions\Domain\Instruction\InstructionRepository;
use App\Shared\Domain\Identifier\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Instructions, Infrastructure: instruction files in the database (table
 * `instructions_instruction`). SQLite treats two nulls as different in a unique index, so the
 * one-name-per-scope rule for globals is kept by `find` before every add, not by the index alone.
 */
final readonly class DoctrineInstructionRepository implements InstructionRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function add(Instruction $instruction): void
	{
		$this->entities->persist($instruction);
		$this->entities->flush();
	}

	public function save(Instruction $instruction): void
	{
		$this->entities->flush();
	}

	public function remove(Instruction $instruction): void
	{
		$this->entities->remove($instruction);
		$this->entities->flush();
	}

	public function find(?ProjectId $projectId, InstructionKind $kind, string $name): ?Instruction
	{
		return $this->entities->getRepository(Instruction::class)->findOneBy(['projectId' => $projectId, 'kind' => $kind->value, 'name' => $name]);
	}

	public function ofScope(?ProjectId $projectId): array
	{
		return array_values($this->entities->getRepository(Instruction::class)->findBy(['projectId' => $projectId], ['kind' => 'ASC', 'name' => 'ASC']));
	}
}
