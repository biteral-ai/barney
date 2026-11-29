<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Providers\Application\Command\ReportLimitsCommand;
use App\Providers\Application\Port\ModelTokens;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Query\ReadTurnQuery;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Time\Clock;

/**
 * Runs, Application: does CheckProviderWork. While the environment is still rebuilding (its new
 * image holds the provider's program), it comes back every WAIT seconds, for an hour at most; a
 * rebuild that failed fails the check with the rebuild's failure. Then it runs the provider's
 * program once, with its own model and no tools, on CheckProviderHandler::QUESTION, waits for it
 * (three minutes at most) and keeps the reply and tokens, or the failure: a key the provider
 * refuses shows there.
 */
#[AsWorkHandler]
final readonly class CheckProviderWorkHandler
{
	public const int WAIT = 10;
	private const int MAX_WAITS = 360;
	private const int MAX_SECONDS = 180;

	public function __construct(
		private TurnRepository $turns,
		private TurnPreparation $preparation,
		private TurnRunner $runner,
		private QueryBus $queries,
		private CommandBus $commands,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	public function __invoke(CheckProviderWork $work): void
	{
		$turn = $this->turns->find(TurnId::fromString($work->turnId));
		if (null === $turn || TurnStatus::Queued !== $turn->status()) {
			return;
		}
		$runId = 'check-'.$turn->id()->toString();
		$target = null;
		try {
			$target = $this->preparation->target($turn->projectKey());
			if (!$this->ready($turn, $target, $work)) {
				return;
			}
			$prepared = $this->preparation->prepareCheck($target, $turn->message());
			$this->runner->start($target, $runId, $prepared['files'], $prepared['turn']);
			$turn->start($this->clock->now());
			$this->turns->save($turn);
			$journal = '';
			$started = time();
			do {
				usleep(500_000);
				$read = $this->runner->read($target, $runId, \strlen($journal));
				$journal .= $read->output;
			} while (null === $read->exitCode && time() - $started < self::MAX_SECONDS);
			if (null === $read->exitCode) {
				throw new \RuntimeException('The provider did not answer within three minutes.');
			}
			$outcome = $this->queries->ask(new ReadTurnQuery($turn->provider(), $journal), TurnOutcome::class);
			$tokens = array_map(static fn (ModelTokens $t): array => ['model' => $t->model, 'input' => $t->input, 'output' => $t->output, 'cacheRead' => $t->cacheRead, 'cacheWrite' => $t->cacheWrite], $outcome->tokens);
			if ($outcome->failed) {
				$turn->fail('' !== $outcome->reply ? $outcome->reply : 'The provider ended in an error (exit code '.$read->exitCode.').', $tokens, $this->clock->now());
			} else {
				$turn->finish($outcome->reply, null, $tokens, $this->clock->now());
			}
			if (null !== $outcome->limits) {
				$this->commands->dispatch(new ReportLimitsCommand($turn->provider(), $outcome->limits));
			}
		} catch (DomainException|\RuntimeException|\InvalidArgumentException $failure) {
			$turn->fail($failure->getMessage(), $turn->tokens(), $this->clock->now());
		} finally {
			if (null !== $target && TurnStatus::Queued !== $turn->status()) {
				$this->runner->clean($target, $runId);
			}
		}
		$this->turns->save($turn);
	}

	/**
	 * Whether the environment runs this provider's program now. When it is still rebuilding, the
	 * check is queued again for later and false is answered; a rebuild that failed, or an environment
	 * that uses another provider, fails it.
	 *
	 * @throws \RuntimeException
	 */
	private function ready(Turn $turn, EnvironmentTarget $target, CheckProviderWork $work): bool
	{
		if ($target->busy) {
			if ($work->waited >= self::MAX_WAITS) {
				throw new \RuntimeException('The environment was still being rebuilt an hour later.');
			}
			$this->work->queue(new CheckProviderWork($work->turnId, $work->waited + 1), self::WAIT);

			return false;
		}
		if ($target->provider !== $turn->provider()) {
			throw new \RuntimeException('The project no longer uses this provider.');
		}
		if ($target->rebuildNeeded) {
			throw new \RuntimeException('The environment could not be rebuilt: '.($target->lastFailure ?? 'no reason was given.'));
		}

		return true;
	}
}
