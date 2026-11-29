<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Providers\Application\Command\ReportLimitsCommand;
use App\Providers\Application\Port\ModelTokens;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Query\ReadTurnQuery;
use App\Runs\Application\Event\TitleSuggested;
use App\Runs\Application\Port\TurnRunner;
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
 * Runs, Application: does NameJobWork on the quick worker: runs the program's lightest model once,
 * with no tools and no instructions, on a prompt asking for a title of a few words, waits for it
 * (two minutes at most), keeps its tokens and announces TitleSuggested, with no title when it
 * failed (the failure stays on the turn).
 */
#[AsWorkHandler]
final readonly class NameJobWorkHandler
{
	private const int MAX_SECONDS = 120;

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

	public function __invoke(NameJobWork $work): void
	{
		$turn = $this->turns->find(TurnId::fromString($work->turnId));
		if (null === $turn || TurnStatus::Queued !== $turn->status()) {
			return;
		}
		$runId = 'title-'.$turn->id()->toString();
		$target = null;
		$title = null;
		try {
			$target = $this->preparation->target($turn->projectKey());
			$prepared = $this->preparation->prepareLight($target, self::prompt($turn->message()));
			$this->runner->start($target, $runId, $prepared['files'], $prepared['turn']);
			$turn->start($this->clock->now());
			$this->turns->save($turn);
			$journal = '';
			$started = time();
			do {
				usleep(300_000);
				$read = $this->runner->read($target, $runId, \strlen($journal));
				$journal .= $read->output;
			} while (null === $read->exitCode && time() - $started < self::MAX_SECONDS);
			if (null === $read->exitCode) {
				throw new \RuntimeException('Naming the job took more than two minutes.');
			}
			$outcome = $this->queries->ask(new ReadTurnQuery($turn->provider(), $journal, true), TurnOutcome::class);
			$tokens = array_map(static fn (ModelTokens $t): array => ['model' => $t->model, 'input' => $t->input, 'output' => $t->output, 'cacheRead' => $t->cacheRead, 'cacheWrite' => $t->cacheWrite], $outcome->tokens);
			if ($outcome->failed) {
				$turn->fail('' !== $outcome->reply ? $outcome->reply : 'The program ended without a title.', $tokens, $this->clock->now());
			} else {
				$turn->finish($outcome->reply, null, $tokens, $this->clock->now());
				$title = self::clean($outcome->reply);
			}
			if (null !== $outcome->limits) {
				$this->commands->dispatch(new ReportLimitsCommand($turn->provider(), $outcome->limits));
			}
		} catch (DomainException|\RuntimeException|\InvalidArgumentException $failure) {
			$turn->fail($failure->getMessage(), $turn->tokens(), $this->clock->now());
		} finally {
			if (null !== $target) {
				$this->runner->clean($target, $runId);
			}
		}
		$this->turns->save($turn);
		$this->events->publish(new TitleSuggested($turn->projectId()->toString(), $turn->job(), '' === $title ? null : $title, $turn->message()));
	}

	public static function prompt(string $firstMessage): string
	{
		return implode("\n", [
			'Give a short title, of two to six words, for the job this message starts.',
			'Answer with the title only: no quotes, no full stop, no explanation. Use the message\'s language.',
			'',
			'The message:',
			'"""',
			mb_substr($firstMessage, 0, 4000),
			'"""',
		]);
	}

	/**
	 * The title as the model wrote it, without what models tend to add around it: the first line,
	 * no quotes, no "Title:", no full stop, at most 80 characters.
	 */
	public static function clean(string $reply): string
	{
		$first = strtok(trim($reply), "\n");
		$line = trim(false === $first ? '' : $first);
		$line = preg_replace('/^(title|titulo|título)\s*:\s*/iu', '', $line) ?? $line;
		$line = trim($line, " \t\"'`*#“”‘’«»");
		$line = rtrim($line, '.');

		return mb_substr(trim($line), 0, 80);
	}
}
