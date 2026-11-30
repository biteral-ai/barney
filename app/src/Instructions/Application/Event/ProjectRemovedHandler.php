<?php

declare(strict_types=1);

namespace App\Instructions\Application\Event;

use App\Instructions\Domain\Instruction\InstructionRepository;
use App\Projects\Application\Event\ProjectRemoved;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Instructions, Application: a project being removed takes its own instructions with it (the
 * global ones stay).
 */
#[AsEventHandler]
final readonly class ProjectRemovedHandler
{
	public function __construct(private InstructionRepository $instructions)
	{
	}

	public function __invoke(ProjectRemoved $event): void
	{
		foreach ($this->instructions->ofScope(ProjectId::fromString($event->projectId)) as $instruction) {
			$this->instructions->remove($instruction);
		}
	}
}
