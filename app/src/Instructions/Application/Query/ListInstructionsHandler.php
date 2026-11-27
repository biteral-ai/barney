<?php

declare(strict_types=1);

namespace App\Instructions\Application\Query;

use App\Instructions\Application\Command\Scopes;
use App\Instructions\Domain\Instruction\Instruction;
use App\Instructions\Domain\Instruction\InstructionRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Instructions, Application: handles ListInstructionsQuery.
 */
#[AsQueryHandler]
final readonly class ListInstructionsHandler
{
	public function __construct(
		private InstructionRepository $instructions,
		private Scopes $scopes,
	) {
	}

	public function __invoke(ListInstructionsQuery $query): InstructionsView
	{
		return new InstructionsView(array_map(
			static fn (Instruction $file): InstructionView => new InstructionView($file->kind()->value, $file->name(), $file->description(), $file->body(), $file->updatedAt()),
			$this->instructions->ofScope($this->scopes->project($query->scope)),
		));
	}
}
