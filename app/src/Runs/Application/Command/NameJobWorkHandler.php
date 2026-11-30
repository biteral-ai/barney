<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Runs\Application\Event\TitleSuggested;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Application\Bus\EventBus;
use App\Shared\Application\Bus\WorkQueue;

/**
 * Runs, Application: does NameJobWork on the quick worker: one step (TurnStepper) of a turn that
 * runs the program's lightest model once, with no tools and no instructions, on a prompt asking
 * for a title of a few words, then the work queues itself again after the step's delay. Two
 * minutes at most. Once it has ended it announces TitleSuggested, with no title when it failed
 * (the failure stays on the turn).
 */
#[AsWorkHandler]
final readonly class NameJobWorkHandler
{
	public const int MAX_SECONDS = 120;

	public function __construct(
		private TurnRepository $turns,
		private TurnPreparation $preparation,
		private TurnStepper $stepper,
		private WorkQueue $work,
		private EventBus $events,
	) {
	}

	public function __invoke(NameJobWork $work): void
	{
		$turn = $this->turns->find(TurnId::fromString($work->turnId));
		if (null === $turn || !$turn->status()->isOpen()) {
			return;
		}
		$prepare = fn (EnvironmentTarget $target): array => $this->preparation->prepareLight($target, self::prompt($turn->message()));
		$step = $this->stepper->step($turn, 'title-'.$turn->id()->toString(), $prepare, self::MAX_SECONDS, $work->failures, true);
		if (!$step->ended) {
			$this->work->queue(new NameJobWork($work->turnId, $step->failures), $step->delay);

			return;
		}
		$title = TurnStatus::Finished === $turn->status() ? self::clean((string) $turn->reply()) : '';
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
