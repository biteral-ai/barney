<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: an image could not be pulled: its registry wants a login (a private
 * image), or Docker Hub's limit of pulls without one was reached.
 */
final readonly class RegistryLoginSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		$limit = '/toomanyrequests|reached your (unauthenticated )?pull rate limit/i';
		if (1 === preg_match($limit, $output)) {
			return [new Problem(ProblemKind::PullLimit, null, Diagnosis::lines($output, $limit, 1))];
		}
		$pattern = '/pull access denied|unauthorized: authentication required|denied: requested access to the resource is denied|no basic auth credentials|unauthorized: incorrect username or password/i';
		if (1 !== preg_match($pattern, $output)) {
			return [];
		}
		$subject = match (true) {
			1 === preg_match('/pull access denied for (\S+?),/', $output, $match) => $match[1],
			1 === preg_match('/Head "https:\/\/([^\/"]+)\/v2\/([^"]+?)\/manifests/', $output, $match) => $match[1].'/'.$match[2],
			1 === preg_match('/failed to resolve reference "([^"]+)"/', $output, $match) => $match[1],
			default => null,
		};

		return [new Problem(ProblemKind::RegistryLogin, $subject, Diagnosis::lines($output, $pattern, 2))];
	}
}
