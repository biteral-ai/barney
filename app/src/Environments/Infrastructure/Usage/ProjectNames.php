<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Usage;

use App\Projects\Application\Query\ProjectsView;

/**
 * Environments, Infrastructure: the names of projects given by key, for the ports that tell
 * another context which projects use what (a project gone since keeps its key).
 */
final class ProjectNames
{
	/**
	 * @param list<string> $keys
	 *
	 * @return list<string>
	 */
	public static function of(array $keys, ProjectsView $projects): array
	{
		$names = [];
		foreach ($projects->projects as $project) {
			$names[$project->key] = $project->name;
		}

		return array_map(static fn (string $key): string => $names[$key] ?? $key, $keys);
	}
}
