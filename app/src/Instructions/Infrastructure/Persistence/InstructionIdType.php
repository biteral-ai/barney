<?php

declare(strict_types=1);

namespace App\Instructions\Infrastructure\Persistence;

use App\Instructions\Domain\Instruction\InstructionId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Instructions, Infrastructure: the `instruction_id` column type.
 */
final class InstructionIdType extends UuidType
{
	protected function idClass(): string
	{
		return InstructionId::class;
	}
}
