<?php

declare(strict_types=1);

namespace App\Runs\Application\Event;

use App\Projects\Application\Event\ProjectRemoving;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Runs, Application: a project is not removed while one of its turns is queued or running: its
 * work would come back to nothing.
 */
#[AsEventHandler]
final readonly class ProjectRemovingHandler
{
	public function __construct(private TurnRepository $turns)
	{
	}

	/**
	 * @throws TurnsStillOpen
	 */
	public function __invoke(ProjectRemoving $event): void
	{
		if ($this->turns->anyOpenIn(ProjectId::fromString($event->projectId))) {
			throw TurnsStillOpen::in($event->projectKey);
		}
	}
}
