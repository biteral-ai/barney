<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: says why a step stopped, from what it printed and how it ended
 * (docs/decisions/2026-12-01-saying-why.md). Every Symptom is asked; what they recognise is kept,
 * each cause once. When none recognises anything the cause is unknown, with the end of what was
 * printed as its evidence, so the page always has the lines to show.
 */
final readonly class Diagnosis
{
	/** How many lines of the output's end an unknown cause shows. */
	private const int UNKNOWN_LINES = 12;

	/**
	 * @param iterable<Symptom> $symptoms
	 */
	public function __construct(
		private iterable $symptoms,
	) {
	}

	/**
	 * @return non-empty-list<Problem>
	 */
	public function of(string $step, string $output, ?CommandRun $run = null): array
	{
		$output = self::plain($output);
		$problems = [];
		foreach ($this->symptoms as $symptom) {
			foreach ($symptom->found($step, $output, $run) as $problem) {
				$problems[$problem->key()] ??= $problem;
			}
		}
		if ([] === $problems) {
			return [new Problem(ProblemKind::Unknown, null, self::end($output, self::UNKNOWN_LINES))];
		}

		return array_values($problems);
	}

	/**
	 * The lines of `$output` matching `$pattern`, with the one before each, as evidence.
	 */
	public static function lines(string $output, string $pattern, int $most = 4): string
	{
		$lines = explode("\n", $output);
		$kept = [];
		foreach ($lines as $index => $line) {
			if (1 === preg_match($pattern, $line)) {
				if ($index > 0 && '' !== trim($lines[$index - 1])) {
					$kept[$index - 1] = rtrim($lines[$index - 1]);
				}
				$kept[$index] = rtrim($line);
			}
		}

		return implode("\n", \array_slice($kept, -$most * 2));
	}

	/**
	 * The last `$lines` lines of `$output` that say something.
	 */
	public static function end(string $output, int $lines): string
	{
		$kept = array_values(array_filter(explode("\n", $output), static fn (string $line): bool => '' !== trim($line)));

		return implode("\n", array_map(rtrim(...), \array_slice($kept, -$lines)));
	}

	/**
	 * The output as lines of text: colour codes out, a line redrawn with a carriage return kept as
	 * its last state.
	 */
	private static function plain(string $output): string
	{
		$output = (string) preg_replace('/\x1b\[[0-9;?]*[ -\/]*[@-~]/', '', $output);
		$output = str_replace("\r\n", "\n", $output);

		return (string) preg_replace('/^.*\r(?!$)/m', '', $output);
	}
}
