<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: a command called a program the image does not hold: a shell's
 * `not found`, make's `No such file or directory` for a recipe's first word, Docker's `executable
 * file not found`. `sudo` is not this (NeedsRootSymptom).
 */
final readonly class MissingProgramSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		$patterns = [
			'/^(?:\S+: )?(?:line )?\d*:? ?([A-Za-z0-9._+-]+): (?:command )?not found$/m',
			'/^(?:ba|da|z)?sh: (?:\d+: )?(?:line \d+: )?([A-Za-z0-9._+-]+): (?:command )?not found$/m',
			'/^([A-Za-z0-9._+-]+): command not found$/m',
			'/^make(?:\[\d+\])?: ([A-Za-z0-9._+-]+): No such file or directory$/m',
			'/^env: [\'‘]([A-Za-z0-9._+-]+)[\'’]: No such file or directory$/m',
			'/exec: "([A-Za-z0-9._+-]+)": executable file not found in \$PATH/',
		];
		$problems = [];
		foreach ($patterns as $pattern) {
			if (preg_match_all($pattern, $output, $matches) > 0) {
				foreach ($matches[1] as $program) {
					if ('sudo' !== $program) {
						$problems[$program] ??= new Problem(ProblemKind::MissingProgram, $program, Diagnosis::lines($output, '/\b'.preg_quote($program, '/').'\b.*(not found|No such file)/', 2));
					}
				}
			}
		}

		return array_values($problems);
	}
}
