<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: the step did not end within its time limit. Its evidence is the end
 * of what it printed: a command that waits for an answer nobody gives ends there, on its question.
 */
final readonly class TimedOutSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		if (true !== $run?->timedOut && !str_contains($output, 'It did not end within')) {
			return [];
		}

		return [new Problem(ProblemKind::TimedOut, null, Diagnosis::end($output, 6))];
	}
}
