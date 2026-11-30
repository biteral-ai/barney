<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Jobs\Application\Command\StartJobCommand;
use App\Jobs\Application\Command\SuggestTitleCommand;
use App\Runs\Application\Command\NameJobCommand;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;

/**
 * Conversations, Application: handles StartConversationCommand.
 *
 * A job is started with no title; the naming is queued on the quick worker (Runs' NameJobCommand)
 * so the title comes while the first turn runs. If the naming cannot even be queued (no provider
 * yet), the message's first words stand in at once. Then the message is posted as any other.
 */
#[AsCommandHandler]
final readonly class StartConversationHandler
{
	public function __construct(private CommandBus $commands)
	{
	}

	/**
	 * @throws \InvalidArgumentException when the message is empty
	 */
	public function __invoke(StartConversationCommand $command): string
	{
		if ('' === trim($command->body)) {
			throw new \InvalidArgumentException('Write what the job is about.');
		}
		$jobId = $this->commands->dispatch(new StartJobCommand($command->projectId));
		\assert(\is_string($jobId));
		try {
			$this->commands->dispatch(new NameJobCommand($command->projectId, $command->projectKey, $jobId, $command->body));
		} catch (DomainException) {
			$this->commands->dispatch(new SuggestTitleCommand($command->projectId, $jobId, null, $command->body));
		}
		$this->commands->dispatch(new PostMessageCommand($command->projectId, $command->projectKey, $jobId, $command->authorName, $command->body, $command->effort, $command->model));

		return $jobId;
	}
}
