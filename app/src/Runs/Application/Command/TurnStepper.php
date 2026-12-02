<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Application\Command\StartEnvironmentStepCommand;
use App\Environments\Application\Query\EnvironmentTarget;
use App\Providers\Application\Command\RecordSpendingCommand;
use App\Providers\Application\Command\ReportCredentialCommand;
use App\Providers\Application\Command\ReportLimitsCommand;
use App\Providers\Application\Port\ModelTokens;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Query\DescribeProgressQuery;
use App\Providers\Application\Query\PreparedTurn;
use App\Providers\Application\Query\ProgressView;
use App\Providers\Application\Query\ReadTurnQuery;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Time\Clock;

/**
 * Runs, Application: one step of a turn, whatever it is for; the work that follows a turn takes a
 * step, then comes back after the delay the step answers (TurnStep), so no worker waits on a turn
 * and a worker that stops loses nothing.
 *
 * - A queued turn starts once its environment is free, runs the turn's provider and holds that
 *   provider's program: while a step runs there the turn comes back later, an hour at most; an
 *   image out of date (the program updated while a turn ran) is rebuilt on this turn's asking; a
 *   rebuild that failed, or another provider chosen since, fails the turn.
 * - A running turn reads what the program printed since the turn's cursor (a piece at a time),
 *   keeps a line per action, and saves. A read that does not reach the container is tried again a
 *   few times before the turn fails; a turn that runs past its time, or prints more than a turn
 *   ever should, is stopped and fails.
 * - When the program has ended, its whole journal is read, the outcome kept (its error output too
 *   when it gives no reason), its folder removed.
 *
 * Whatever goes wrong, the turn never stays open: it fails, its program is stopped and its folder
 * removed; a failure that is not a broken rule is thrown again once the turn is saved, so it is
 * logged.
 */
final readonly class TurnStepper
{
	/** Seconds between two reads of a running turn. */
	public const int POLL = 1;

	/** Seconds before a turn waiting for its environment looks again. */
	public const int WAIT = 10;

	/** How long a turn may wait for its environment, in seconds. */
	public const int MAX_WAIT = 3600;

	/** Reads in a row that may fail before the turn does. */
	public const int MAX_FAILURES = 5;

	/** What one read takes of the journal at most. */
	public const int CHUNK = 1048576;

	/** What a turn may print in all; past it the program is stopped. */
	public const int MAX_JOURNAL = 67108864;

	public function __construct(
		private TurnRepository $turns,
		private TurnPreparation $preparation,
		private TurnRunner $runner,
		private QueryBus $queries,
		private CommandBus $commands,
		private Clock $clock,
	) {
	}

	/**
	 * @param string                                                                   $runId      the turn's folder in the container
	 * @param callable(EnvironmentTarget): array{files: TurnFiles, turn: PreparedTurn} $prepare    what the turn starts with
	 * @param int                                                                      $maxSeconds how long it may run
	 * @param int                                                                      $failures   reads in a row that failed so far
	 * @param bool                                                                     $light      it runs on the program's lightest model
	 */
	public function step(Turn $turn, string $runId, callable $prepare, int $maxSeconds, int $failures, bool $light): TurnStep
	{
		$target = null;
		try {
			$target = $this->preparation->target($turn->projectKey());
			if (TurnStatus::Queued === $turn->status()) {
				return $this->begin($turn, $target, $runId, $prepare);
			}

			return $this->follow($turn, $target, $runId, $maxSeconds, $failures, $light);
		} catch (\Throwable $failure) {
			$this->give($turn, $target, $runId, $failure instanceof DomainException || $failure instanceof \RuntimeException || $failure instanceof \InvalidArgumentException ? $failure->getMessage() : 'Barney failed while following this turn.');
			if (!$failure instanceof DomainException && !$failure instanceof \RuntimeException && !$failure instanceof \InvalidArgumentException) {
				throw $failure;
			}

			return TurnStep::ended();
		}
	}

	/**
	 * @param callable(EnvironmentTarget): array{files: TurnFiles, turn: PreparedTurn} $prepare
	 */
	private function begin(Turn $turn, EnvironmentTarget $target, string $runId, callable $prepare): TurnStep
	{
		$waitedTooLong = $this->clock->now()->getTimestamp() - $turn->queuedAt()->getTimestamp() > self::MAX_WAIT;
		if ($target->busy) {
			if ($waitedTooLong) {
				throw new \RuntimeException('The project\'s environment was busy for more than an hour.');
			}

			return TurnStep::again(self::WAIT);
		}
		if ($target->provider !== $turn->provider()) {
			throw new \RuntimeException('The project no longer uses this AI provider.');
		}
		if ($target->imageOutdated) {
			// Its image lacks what this turn needs and nothing is rebuilding it: a rebuild that failed
			// fails the turn with its reason; otherwise this turn asks for the rebuild and waits for it.
			if (null !== $target->rebuildFailure) {
				throw new \RuntimeException('The project\'s environment could not be rebuilt: '.$target->rebuildFailure);
			}
			if ($waitedTooLong) {
				throw new \RuntimeException('The project\'s environment waited more than an hour to be rebuilt.');
			}
			try {
				$this->commands->dispatch(new StartEnvironmentStepCommand($turn->projectKey(), EnvironmentSteps::CREATE));
			} catch (DomainException) {
				// Busy since, or another turn still runs there: this one looks again later.
			}

			return TurnStep::again(self::WAIT);
		}
		$prepared = $prepare($target);
		$this->runner->start($target, $runId, $prepared['files'], $prepared['turn']);
		$turn->start($this->clock->now());
		$this->turns->save($turn);

		return TurnStep::again(self::POLL);
	}

	private function follow(Turn $turn, EnvironmentTarget $target, string $runId, int $maxSeconds, int $failures, bool $light): TurnStep
	{
		$startedAt = $turn->startedAt() ?? $turn->queuedAt();
		if ($this->clock->now()->getTimestamp() - $startedAt->getTimestamp() > $maxSeconds) {
			throw new \RuntimeException('The turn ran for more than '.intdiv($maxSeconds, 60).' minutes and was stopped.');
		}
		try {
			$read = $this->runner->read($target, $runId, $turn->cursor(), self::CHUNK);
		} catch (\RuntimeException $unreachable) {
			if ($failures + 1 >= self::MAX_FAILURES) {
				throw new \RuntimeException('The turn could not be followed: '.$unreachable->getMessage());
			}

			return TurnStep::again(self::POLL * 2 ** ($failures + 1), $failures + 1);
		}
		// The exit code was read first: with it, all that is left is in this read, unless the read
		// was cut at its size.
		$finished = null !== $read->exitCode && \strlen($read->output) < self::CHUNK;
		$complete = strrpos($read->output, "\n");
		$taken = $finished ? $read->output : (false === $complete ? '' : substr($read->output, 0, $complete + 1));
		if ('' !== $taken) {
			$lines = $this->queries->ask(new DescribeProgressQuery($turn->provider(), $taken), ProgressView::class)->lines;
			$turn->read(\strlen($taken), $lines);
			$this->turns->save($turn);
		} elseif (\strlen($read->output) >= self::CHUNK) {
			// One line longer than a read (a tool's large result): passed over a read at a time, or
			// the cursor would never move and the turn would only end at its time limit. Its pieces
			// describe no progress.
			$turn->read(\strlen($read->output), []);
			$this->turns->save($turn);
		}
		if ($turn->cursor() > self::MAX_JOURNAL) {
			throw new \RuntimeException('The turn printed more than '.intdiv(self::MAX_JOURNAL, 1048576).' MB and was stopped.');
		}
		if (!$finished) {
			return TurnStep::again(self::POLL);
		}
		$this->end($turn, $target, $runId, $light);

		return TurnStep::ended();
	}

	/**
	 * Reads the whole journal, keeps the outcome, removes the folder, saves.
	 */
	private function end(Turn $turn, EnvironmentTarget $target, string $runId, bool $light): void
	{
		$journal = $this->runner->read($target, $runId, 0, self::MAX_JOURNAL)->output;
		$outcome = $this->queries->ask(new ReadTurnQuery($turn->provider(), $journal, $light, $turn->model()), TurnOutcome::class);
		$tokens = array_map(static fn (ModelTokens $t): array => ['model' => $t->model, 'input' => $t->input, 'output' => $t->output, 'cacheRead' => $t->cacheRead, 'cacheWrite' => $t->cacheWrite], $outcome->tokens);
		if ($outcome->failed) {
			$why = '' !== $outcome->reply ? $outcome->reply : $this->runner->errors($target, $runId);
			$turn->fail('' !== $why ? $why : 'The agent\'s program ended without an answer.', $tokens, $this->clock->now());
		} else {
			$turn->finish($outcome->reply, $outcome->sessionId, $tokens, $this->clock->now());
		}
		$this->turns->save($turn);
		$this->tidy($target, $runId, false);
		// Refused (an expired token): the provider says so, in its words, until a new one is given.
		// Refused for another lasting reason (no credit left): said until a turn goes through. Let
		// in: a refusal before is over. A turn that failed for any other reason says nothing.
		if ($outcome->credentialRefused || null !== $outcome->providerError || !$outcome->failed) {
			try {
				$this->commands->dispatch(new ReportCredentialCommand($turn->provider(), $outcome->credentialRefused, $outcome->credentialRefused ? $outcome->reply : null, $outcome->credentialRefused ? null : $outcome->providerError));
			} catch (DomainException) {
				// The provider may be gone since; the turn is kept.
			}
		}
		if (null !== $outcome->limits) {
			try {
				$this->commands->dispatch(new ReportLimitsCommand($turn->provider(), $outcome->limits));
			} catch (DomainException) {
				// The limits are a courtesy; the turn's outcome is already kept.
			}
		}
		if (null !== $outcome->cost && $outcome->cost > 0) {
			try {
				$this->commands->dispatch(new RecordSpendingCommand($turn->provider(), $outcome->cost));
			} catch (DomainException) {
				// As the limits: the provider may be gone since; the turn is kept.
			}
		}
	}

	/**
	 * Fails the turn (if it is still open), stops its program and removes its folder, and saves.
	 */
	private function give(Turn $turn, ?EnvironmentTarget $target, string $runId, string $why): void
	{
		if ($turn->status()->isOpen()) {
			$turn->fail($why, $turn->tokens(), $this->clock->now());
		}
		$this->turns->save($turn);
		if (null !== $target) {
			$this->tidy($target, $runId, true);
		}
	}

	/**
	 * Stops the program when it may still run, and removes the turn's folder; a container that
	 * cannot be reached is left as it is (the turn's outcome is what matters).
	 */
	private function tidy(EnvironmentTarget $target, string $runId, bool $stop): void
	{
		try {
			if ($stop) {
				$this->runner->stop($target, $runId);
			}
			$this->runner->clean($target, $runId);
		} catch (DomainException|\RuntimeException) {
			// The container cannot be reached (or the host is not ready): the folder stays there,
			// harmless, and the next turn has a folder of its own.
		}
	}
}
