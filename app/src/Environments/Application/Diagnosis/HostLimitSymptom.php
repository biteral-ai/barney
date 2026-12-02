<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: the work host itself is what stopped it: a kernel setting too low
 * for what the project runs (Elasticsearch's memory maps, a watcher's files), no memory left for
 * the container, or no room on the disk.
 */
final readonly class HostLimitSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		$problems = [];
		$settings = [
			'vm.max_map_count' => '/max virtual memory areas vm\.max_map_count \[\d+\] is too low/',
			'fs.inotify.max_user_watches' => '/System limit for number of file watchers reached|inotify watch limit reached|ENOSPC.*inotify/i',
		];
		foreach ($settings as $setting => $pattern) {
			if (1 === preg_match($pattern, $output)) {
				$problems[] = new Problem(ProblemKind::HostSetting, $setting, Diagnosis::lines($output, $pattern, 1));
			}
		}
		$disk = '/no space left on device/i';
		if ([] === $problems && 1 === preg_match($disk, $output)) {
			$problems[] = new Problem(ProblemKind::OutOfDisk, null, Diagnosis::lines($output, $disk, 2));
		}
		$memory = '/Out of memory|OOMKilled|Cannot allocate memory|JavaScript heap out of memory|^Killed$/m';
		if (137 === $run?->exitCode || 1 === preg_match($memory, $output)) {
			$problems[] = new Problem(ProblemKind::OutOfMemory, null, Diagnosis::lines($output, $memory, 2));
		}

		return $problems;
	}
}
