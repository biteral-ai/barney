<?php

declare(strict_types=1);

namespace App\Conversations\Application\Event;

use App\Jobs\Application\Command\SuggestTitleCommand;
use App\Runs\Application\Event\TitleSuggested;
use App\Shared\Application\Bus\AsEventHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\NotFound;

/**
 * Conversations, Application: the title Runs suggested for a job (or none, when naming it failed)
 * goes to Jobs. A job deleted meanwhile is let go.
 */
#[AsEventHandler]
final readonly class TitleSuggestedHandler
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(TitleSuggested $event): void
	{
		try {
			$this->commands->dispatch(new SuggestTitleCommand($event->projectId, $event->jobId, $event->title, $event->firstMessage));
		} catch (NotFound) {
		}
	}
}
