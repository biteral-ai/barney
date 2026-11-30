<?php

declare(strict_types=1);

namespace App\Conversations\Application\Event;

use App\Conversations\Domain\Message\MessageRepository;
use App\Projects\Application\Event\ProjectRemoved;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Conversations, Application: a project being removed takes its jobs' conversations with it.
 */
#[AsEventHandler]
final readonly class ProjectRemovedHandler
{
	public function __construct(private MessageRepository $messages)
	{
	}

	public function __invoke(ProjectRemoved $event): void
	{
		$this->messages->removeOfProject(ProjectId::fromString($event->projectId));
	}
}
