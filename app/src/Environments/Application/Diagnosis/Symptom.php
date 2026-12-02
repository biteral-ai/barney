<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;

/**
 * Environments, Application: one cause Barney knows for a step that stopped
 * (docs/decisions/2026-12-01-saying-why.md). It reads what the step printed and how it ended, and
 * answers the problems it recognises there, none when it is not its cause. A new cause is a class
 * implementing this (config/services.yaml hands every one to Diagnosis), a case of ProblemKind,
 * and its texts on the project's page.
 */
interface Symptom
{
	/**
	 * @param string          $step   the step that stopped (EnvironmentSteps)
	 * @param string          $output what it printed, or why it failed in the host's words
	 * @param CommandRun|null $run    how the project's command ended, when the step ran one
	 *
	 * @return list<Problem>
	 */
	public function found(string $step, string $output, ?CommandRun $run): array;
}
