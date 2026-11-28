<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Conversations\Domain\Message\MessageRepository;
use App\Jobs\Application\Command\DeleteJobCommand;
use App\Jobs\Application\Query\JobView;
use App\Jobs\Application\Query\ShowJobQuery;
use App\Runs\Application\Command\ForgetJobTurnsCommand;
use App\Runs\Application\Query\JobTurnsQuery;
use App\Runs\Application\Query\JobTurnsView;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Conversations, Application: handles DiscardJobCommand, in one transaction: the job's messages,
 * its turns (Runs), then the job (Jobs).
 */
#[AsCommandHandler]
final readonly class DiscardJobHandler
{
	public function __construct(
		private MessageRepository $messages,
		private QueryBus $queries,
		private CommandBus $commands,
	) {
	}

	/**
	 * @throws NotFound  when the job is not the project's
	 * @throws AgentBusy while one of its turns is queued or running
	 */
	public function __invoke(DiscardJobCommand $command): void
	{
		$job = $this->queries->ask(new ShowJobQuery($command->projectId, $command->jobId), JobView::class);
		if ($this->queries->ask(new JobTurnsQuery($command->projectId, $job->id), JobTurnsView::class)->anyOpen()) {
			throw AgentBusy::create();
		}
		$this->messages->removeOfJob(ProjectId::fromString($command->projectId), $job->id);
		$this->commands->dispatch(new ForgetJobTurnsCommand($command->projectId, $job->id));
		$this->commands->dispatch(new DeleteJobCommand($command->projectId, $job->id));
	}
}
