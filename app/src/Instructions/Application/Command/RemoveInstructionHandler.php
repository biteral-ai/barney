<?php

declare(strict_types=1);

namespace App\Instructions\Application\Command;

use App\Instructions\Domain\Instruction\InstructionKind;
use App\Instructions\Domain\Instruction\InstructionRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;

/**
 * Instructions, Application: handles RemoveInstructionCommand.
 */
#[AsCommandHandler]
final readonly class RemoveInstructionHandler
{
	public function __construct(
		private InstructionRepository $instructions,
		private Scopes $scopes,
	) {
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(RemoveInstructionCommand $command): bool
	{
		$kind = InstructionKind::tryFrom($command->kind) ?? throw new \InvalidArgumentException('The kind is guide, rule or skill.');
		$instruction = $this->instructions->find($this->scopes->project($command->scope), $kind, $command->name);
		if (null === $instruction) {
			return false;
		}
		$this->instructions->remove($instruction);

		return true;
	}
}
