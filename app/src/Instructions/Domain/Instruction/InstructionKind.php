<?php

declare(strict_types=1);

namespace App\Instructions\Domain\Instruction;

/**
 * Instructions, Domain: what an instruction file is to an agent.
 *
 * - Guide: general guidance, read at the start of every turn (like a CLAUDE.md).
 * - Rule: a rule always in force, read at the start of every turn. Rules scoped to some paths stay
 *   in the repository's own `.claude/rules/`, which the agent also reads.
 * - Skill: a procedure the agent loads when its description fits the task.
 */
enum InstructionKind: string
{
	case Guide = 'guide';
	case Rule = 'rule';
	case Skill = 'skill';
}
