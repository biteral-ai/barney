<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: the repository's server did not let the clone in: it refused the
 * deploy key (not added, or a submodule in another private repository, which needs a key of its
 * own), or answered with another key than the one trusted for it.
 */
final readonly class RepositoryRefusedSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		if (str_contains($output, 'Host key verification failed') || str_contains($output, 'another key than the one trusted')) {
			return [new Problem(ProblemKind::HostKeyChanged, null, Diagnosis::lines($output, '/Host key verification failed|another key/', 2))];
		}
		$pattern = '/Permission denied \(publickey|Repository not found|Could not read from remote repository|refused the deploy key/';
		if (1 !== preg_match($pattern, $output)) {
			return [];
		}
		// A submodule says which repository it could not clone.
		$subject = 1 === preg_match('/clone of \'([^\']+)\' into submodule path/', $output, $match) ? $match[1] : null;

		return [new Problem(ProblemKind::KeyRefused, $subject, Diagnosis::lines($output, $pattern, 2))];
	}
}
