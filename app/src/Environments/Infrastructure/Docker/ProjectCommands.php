<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

/**
 * Environments, Infrastructure: guesses a project's setup and start commands from what its
 * repository holds, for the owner to confirm. A Makefile target wins (the project's own way);
 * otherwise its Compose file; otherwise nothing.
 */
final class ProjectCommands
{
	/**
	 * @param list<string> $makeTargets the Makefile's targets among the usual names
	 * @param string       $composeFile the Compose file found, or empty
	 *
	 * @return array{setup: ?string, start: ?string}
	 */
	public static function suggest(array $makeTargets, string $composeFile): array
	{
		$compose = '' === $composeFile ? null : 'docker compose'.(\in_array($composeFile, ['compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'], true) ? '' : ' --file '.$composeFile);
		$make = static function (array $names) use ($makeTargets): ?string {
			foreach ($names as $name) {
				if (\in_array($name, $makeTargets, true)) {
					return 'make '.$name;
				}
			}

			return null;
		};

		return [
			'setup' => $make(['init', 'setup', 'install', 'bootstrap']) ?? (null === $compose ? null : $compose.' up -d --build'),
			'start' => $make(['start', 'up', 'run', 'dev']) ?? (null === $compose ? null : $compose.' up -d'),
		];
	}
}
