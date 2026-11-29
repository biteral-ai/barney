<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Providers\Application\Command\ReportLimitsCommand;
use App\Providers\Application\Port\ModelTokens;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Query\DescribeProgressQuery;
use App\Providers\Application\Query\ProgressView;
use App\Providers\Application\Query\ReadTurnQuery;
use App\Runs\Application\Event\TurnEnded;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\EventBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Time\Clock;

/**
 * Runs, Application: does RunTurnWork in the worker.
 *
 * It starts the turn (unless a worker that stopped already had), then reads its journal from the
 * turn's cursor every second, keeping a line per action the agent takes, saved at most every two
 * seconds so the job's page follows it. When the program ends it reads the outcome, keeps the
 * tokens and the limits, cleans the turn's folder, and announces TurnEnded. A turn longer than
 * thirty minutes is ended as failed.
 */
#[AsWorkHandler]
final readonly class RunTurnWorkHandler
{
	private const int MAX_SECONDS = 1800;

	public function __construct(
		private TurnRepository $turns,
		private TurnPreparation $preparation,
		private TurnRunner $runner,
		private QueryBus $queries,
		private CommandBus $commands,
		private EventBus $events,
		private Clock $clock,
	) {
	}

	public function __invoke(RunTurnWork $work): void
	{
		$turn = $this->turns->find(TurnId::fromString($work->turnId));
		if (null === $turn || !$turn->status()->isOpen()) {
			return;
		}
		$target = null;
		$journal = '';
		try {
			$target = $this->preparation->target($turn->projectKey());
			if (TurnStatus::Queued === $turn->status()) {
				$prepared = $this->preparation->prepare($target, $turn->projectKey(), $this->runId($turn), $turn->message(), $turn->resumedSessionId(), $this->briefing($work->jobTitle), $turn->effort());
				$this->runner->start($target, $this->runId($turn), $prepared['files'], $prepared['turn']);
				$turn->start($this->clock->now());
				$this->turns->save($turn);
			} else {
				$journal = $this->runner->read($target, $this->runId($turn), 0)->output;
				$journal = substr($journal, 0, $turn->cursor());
			}
			$journal = $this->follow($turn, $target, $journal);
			$outcome = $this->queries->ask(new ReadTurnQuery($turn->provider(), $journal), TurnOutcome::class);
			$tokens = array_map(static fn (ModelTokens $t): array => ['model' => $t->model, 'input' => $t->input, 'output' => $t->output, 'cacheRead' => $t->cacheRead, 'cacheWrite' => $t->cacheWrite], $outcome->tokens);
			if ($outcome->failed) {
				$turn->fail('' !== $outcome->reply ? $outcome->reply : 'The agent\'s program ended without an answer.', $tokens, $this->clock->now());
			} else {
				$turn->finish($outcome->reply, $outcome->sessionId, $tokens, $this->clock->now());
			}
			if (null !== $outcome->limits) {
				$this->commands->dispatch(new ReportLimitsCommand($turn->provider(), $outcome->limits));
			}
		} catch (DomainException|\RuntimeException|\InvalidArgumentException $failure) {
			$turn->fail($failure->getMessage(), $turn->tokens(), $this->clock->now());
		} finally {
			if (null !== $target) {
				$this->runner->clean($target, $this->runId($turn));
			}
		}
		$this->turns->save($turn);
		$this->events->publish(new TurnEnded(
			$turn->id()->toString(),
			$turn->projectId()->toString(),
			$turn->jobId(),
			TurnStatus::Failed === $turn->status(),
			TurnStatus::Failed === $turn->status() ? (string) $turn->failure() : (string) $turn->reply(),
			$turn->totalTokens(),
		));
	}

	private function follow(Turn $turn, EnvironmentTarget $target, string $journal): string
	{
		$started = time();
		$lastSaved = 0.0;
		while (true) {
			$read = $this->runner->read($target, $this->runId($turn), $turn->cursor());
			$complete = strrpos($read->output, "\n");
			$finished = null !== $read->exitCode;
			$taken = $finished ? $read->output : (false === $complete ? '' : substr($read->output, 0, $complete + 1));
			if ('' !== $taken) {
				$journal .= $taken;
				$lines = $this->queries->ask(new DescribeProgressQuery($turn->provider(), $taken), ProgressView::class)->lines;
				$turn->read(\strlen($taken), $lines);
				if ($finished || microtime(true) - $lastSaved >= 2.0) {
					$this->turns->save($turn);
					$lastSaved = microtime(true);
				}
			}
			if ($finished) {
				return $journal;
			}
			if (time() - $started > self::MAX_SECONDS) {
				throw new \RuntimeException('The turn ran for more than thirty minutes and was given up.');
			}
			usleep(1_000_000);
		}
	}

	private function runId(Turn $turn): string
	{
		return 'turn-'.$turn->id()->toString();
	}

	/**
	 * What the agent is told about its situation, before the owner's guidance.
	 */
	private function briefing(?string $jobTitle): string
	{
		return implode("\n", [
			'# Working with Barney',
			'',
			'You are working on one job of this project, through Barney, the owner\'s interface to its agents.',
			null === $jobTitle ? 'The job has no title yet: it starts with the message below.' : 'The job: "'.$jobTitle.'".',
			'In this phase you may read and search the repository; you cannot change anything.',
			'When something needs the owner\'s decision, end your reply with that question, plainly.',
		]);
	}
}
