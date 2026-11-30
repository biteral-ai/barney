<?php

declare(strict_types=1);

namespace App\Runs\Application\Event;

use App\Projects\Application\Event\ProjectRemoved;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Runs, Application: a project being removed takes its turns with it (the ledger of what it
 * cost goes too); ProjectRemovingHandler has made sure none is open.
 */
#[AsEventHandler]
final readonly class ProjectRemovedHandler
{
	public function __construct(private TurnRepository $turns)
	{
	}

	public function __invoke(ProjectRemoved $event): void
	{
		$this->turns->removeOfProject(ProjectId::fromString($event->projectId));
	}
}
