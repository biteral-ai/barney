<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: a command wanted to be root, which the agent is not in its
 * container: `sudo` missing or asking for a password, apt refusing its lock. Its subject is the
 * packages the command tried to install, when it says them, since what it wanted them for is
 * done by adding them to the image.
 */
final readonly class NeedsRootSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		$pattern = '/sudo: (command )?not found|sudo: a (terminal|password) is required|sudo: .*no new privileges|Could not open lock file \/var\/lib\/(dpkg|apt)|are you root\?|Permission denied.*\/var\/lib\/apt/i';
		if (1 !== preg_match($pattern, $output)) {
			return [];
		}

		return [new Problem(ProblemKind::NeedsRoot, implode(' ', self::packages($output)), Diagnosis::lines($output, $pattern, 2))];
	}

	/**
	 * The Debian packages an `apt install` in the output names.
	 *
	 * @return list<string>
	 */
	public static function packages(string $text): array
	{
		$packages = [];
		if (preg_match_all('/\bapt(?:-get)?\s+(?:-\S+\s+)*install\s+([^\n;&|]+)/', $text, $matches) > 0) {
			foreach ($matches[1] as $arguments) {
				foreach (explode(' ', (string) preg_replace('/\s+/', ' ', trim($arguments))) as $argument) {
					if (1 === preg_match('/^[a-z0-9][a-z0-9+.-]{1,62}$/D', $argument)) {
						$packages[$argument] = $argument;
					}
				}
			}
		}

		return array_values($packages);
	}
}
