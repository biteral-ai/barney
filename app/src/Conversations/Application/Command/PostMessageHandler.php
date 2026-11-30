<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Conversations\Domain\Message\Message;
use App\Conversations\Domain\Message\MessageId;
use App\Conversations\Domain\Message\MessageRepository;
use App\Jobs\Application\Command\PassTurnCommand;
use App\Jobs\Application\Query\JobView;
use App\Jobs\Application\Query\ShowJobQuery;
use App\Runs\Application\Command\StartTurnCommand;
use App\Runs\Application\Query\JobTurnsQuery;
use App\Runs\Application\Query\JobTurnsView;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Conversations, Application: handles PostMessageCommand.
 *
 * The job must be the project's (Jobs answers NotFound otherwise) and the agent must not be
 * answering already: one turn at a time per job. If the turn cannot even be queued (the project
 * has no environment or provider yet), the reason is written in the conversation and the job
 * stays with the person.
 */
#[AsCommandHandler]
final readonly class PostMessageHandler
{
	public function __construct(
		private MessageRepository $messages,
		private QueryBus $queries,
		private CommandBus $commands,
		private Clock $clock,
	) {
	}

	/**
	 * @throws NotFound
	 * @throws AgentBusy
	 * @throws \InvalidArgumentException
	 */
	public function __invoke(PostMessageCommand $command): void
	{
		$job = $this->queries->ask(new ShowJobQuery($command->projectId, $command->jobId), JobView::class);
		if (null !== $this->queries->ask(new JobTurnsQuery($command->projectId, $command->jobId), JobTurnsView::class)->open()) {
			throw AgentBusy::create();
		}
		$projectId = ProjectId::fromString($command->projectId);
		$this->messages->add(Message::fromPerson(MessageId::generate(), $projectId, $job->id, $command->authorName, $command->body, $this->clock->now()));

		// The job passes to Barney before the turn is queued: the turn may end (and give it back)
		// before this handler returns.
		$this->commands->dispatch(new PassTurnCommand($command->projectId, $job->id, 'barney'));
		try {
			$this->commands->dispatch(new StartTurnCommand($command->projectId, $command->projectKey, $job->id, $job->title, $command->body, $command->effort, $command->model));
		} catch (DomainException $cannot) {
			$this->messages->add(Message::fromBarney(MessageId::generate(), $projectId, $job->id, 'none', 'I cannot answer yet: '.$cannot->getMessage(), true, $this->clock->now()));
			$this->commands->dispatch(new PassTurnCommand($command->projectId, $job->id, 'owner'));
		}
	}
}
