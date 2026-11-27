<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Docker;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Hosts\Application\Port\WorkHosts;
use App\Providers\Application\Query\PreparedTurn;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;

/**
 * Runs, Infrastructure: turns in a project's container, through Hosts' WorkHosts.
 *
 * A turn's files go to `/lenny/turns/<turn>/`, written by root and only readable by the agent, so
 * the agent cannot change the instructions it is given. The program runs as `agent` in the clone;
 * the credential reaches it as one environment variable named in the command (`-e NAME`) whose
 * value only the Docker client holds, so it appears in no command line on either machine. The
 * turn's folder is removed afterwards, whatever happened.
 */
final readonly class DockerTurnRunner implements TurnRunner
{
	private const string ROOT = '/lenny/turns';

	public function __construct(private WorkHosts $hosts)
	{
	}

	public function folder(string $turnId): string
	{
		if (1 !== preg_match('/^[a-z0-9-]{1,64}$/', $turnId)) {
			throw new \InvalidArgumentException('A turn id is lowercase letters, digits and dashes.');
		}

		return self::ROOT.'/'.$turnId;
	}

	public function run(EnvironmentTarget $target, string $turnId, TurnFiles $files, PreparedTurn $turn, int $timeoutSeconds): string
	{
		$folder = $this->folder($turnId);
		try {
			foreach ($files->files as $path => $content) {
				if (1 !== preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$#', $path) || str_contains($path, '..')) {
					throw new \InvalidArgumentException('A turn file path must stay inside the turn\'s folder.');
				}
				$written = $this->hosts->docker($target->hostId, ['exec', '--interactive', '--user', 'root', $target->container, 'sh', '-c', 'umask 022 && mkdir -p "$(dirname "$1")" && cat > "$1"', 'sh', $folder.'/'.$path], $content, 60);
				if (!$written->succeeded()) {
					throw new \RuntimeException('The turn\'s files could not be written: '.$written->failure());
				}
			}

			$result = $this->hosts->docker(
				$target->hostId,
				['exec', '--user', 'agent', '--workdir', $target->workingDirectory, '--env', $turn->credentialVariable, $target->container, ...$turn->command],
				null,
				$timeoutSeconds,
				null,
				[$turn->credentialVariable => $turn->credential],
			);

			return $result->output;
		} finally {
			$this->hosts->docker($target->hostId, ['exec', '--user', 'root', $target->container, 'rm', '-rf', '--', $folder], null, 60);
		}
	}
}
