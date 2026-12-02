<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: a registry of packages refused the request: npm's, Composer's,
 * pip's or Bundler's. Its subject is the file that holds the registry's token, which the project
 * keeps out of its repository (a private file).
 */
final readonly class PackageLoginSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		$kinds = [
			'.npmrc' => '/npm (ERR!|error) code E40[13]|npm (ERR!|error) 40[13] |ERR_PNPM_FETCH_40[13]|YN0035.*40[13]|Request failed "40[13]/',
			'auth.json' => '/Could not authenticate against \S+|Invalid credentials for \'https?:|composer.*HTTP\/\S+ 40[13]/i',
			'pip.conf' => '/40[13] Client Error.*(pypi|simple\/)|ERROR: 40[13] Client Error/i',
			'.bundle/config' => '/Authentication is required for \S+|Bad username or password for \S+/',
		];
		$problems = [];
		foreach ($kinds as $file => $pattern) {
			if (1 === preg_match($pattern, $output)) {
				$problems[] = new Problem(ProblemKind::PackageLogin, $file, Diagnosis::lines($output, $pattern, 2));
			}
		}

		return $problems;
	}
}
