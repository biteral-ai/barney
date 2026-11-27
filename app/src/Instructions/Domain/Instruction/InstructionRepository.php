<?php

declare(strict_types=1);

namespace App\Instructions\Domain\Instruction;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Instructions, Domain port: where instruction files are kept.
 */
interface InstructionRepository
{
	public function add(Instruction $instruction): void;

	public function save(Instruction $instruction): void;

	public function remove(Instruction $instruction): void;

	/**
	 * The file with this kind and name in this scope (a project, or the globals when null).
	 */
	public function find(?ProjectId $projectId, InstructionKind $kind, string $name): ?Instruction;

	/**
	 * Every file of one scope (a project, or the globals when null), by kind then name.
	 *
	 * @return list<Instruction>
	 */
	public function ofScope(?ProjectId $projectId): array;
}
