<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: the project's own Docker, in its container, does not answer.
 */
final readonly class DockerDownSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		$pattern = '/Cannot connect to the Docker daemon|Is the docker daemon running|own Docker did not start/i';

		return 1 === preg_match($pattern, $output) ? [new Problem(ProblemKind::DockerDown, null, Diagnosis::lines($output, $pattern, 1))] : [];
	}
}
