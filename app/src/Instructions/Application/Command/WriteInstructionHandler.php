<?php

declare(strict_types=1);

namespace App\Instructions\Application\Command;

use App\Instructions\Domain\Instruction\Instruction;
use App\Instructions\Domain\Instruction\InstructionId;
use App\Instructions\Domain\Instruction\InstructionKind;
use App\Instructions\Domain\Instruction\InstructionRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Time\Clock;

/**
 * Instructions, Application: handles WriteInstructionCommand.
 */
#[AsCommandHandler]
final readonly class WriteInstructionHandler
{
	public function __construct(
		private InstructionRepository $instructions,
		private Scopes $scopes,
		private Clock $clock,
	) {
	}

	/**
	 * @throws NotFound
	 * @throws \InvalidArgumentException
	 */
	public function __invoke(WriteInstructionCommand $command): void
	{
		$projectId = $this->scopes->project($command->scope);
		$kind = InstructionKind::tryFrom($command->kind) ?? throw new \InvalidArgumentException('The kind is guide, rule or skill.');
		$now = $this->clock->now();
		$instruction = $this->instructions->find($projectId, $kind, $command->name);
		if (null === $instruction) {
			$this->instructions->add(Instruction::write(InstructionId::generate(), $projectId, $kind, $command->name, $command->description, $command->body, $now));

			return;
		}
		$instruction->rewrite($command->description, $command->body, $now);
		$this->instructions->save($instruction);
	}
}
