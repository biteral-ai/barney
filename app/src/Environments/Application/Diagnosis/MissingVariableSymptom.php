<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: the Compose file needs a variable that has no value (it marks it
 * required, `${NAME:?}`). The merely unset ones, which Compose only warns about, are not this.
 */
final readonly class MissingVariableSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		$problems = [];
		if (preg_match_all('/required variable ([A-Za-z_][A-Za-z0-9_]*) is missing a value/', $output, $matches) > 0) {
			foreach ($matches[1] as $name) {
				$problems[$name] ??= new Problem(ProblemKind::MissingVariable, $name, Diagnosis::lines($output, '/required variable '.preg_quote($name, '/').' /', 1));
			}
		}

		return array_values($problems);
	}
}
