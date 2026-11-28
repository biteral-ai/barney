<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Docker;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Hosts\Application\Port\WorkHosts;
use App\Providers\Application\Query\PreparedTurn;
use App\Runs\Application\Port\JournalRead;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;

/**
 * Runs, Infrastructure: turns in a project's container, through Hosts' WorkHosts.
 *
 * A turn's folder is `/barney/turns/<turn>/`, made by root: the files Barney gives the turn are only
 * readable by the agent, so it cannot change the instructions it is given. Only the journal
 * (`journal.jsonl`), the program's error output and its exit code are the agent's to write. The
 * program starts detached (`docker exec --detach`), as `agent`, in the clone; the credential
 * reaches it as one environment variable named in the command (`--env NAME`) whose value only the
 * Docker client holds, so it appears in no command line on either machine.
 */
final readonly class DockerTurnRunner implements TurnRunner
{
	private const string ROOT = '/barney/turns';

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

	public function start(EnvironmentTarget $target, string $turnId, TurnFiles $files, PreparedTurn $turn): void
	{
		$folder = $this->folder($turnId);
		foreach ($files->files as $path => $content) {
			if (1 !== preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$#', $path) || str_contains($path, '..')) {
				throw new \InvalidArgumentException('A turn file path must stay inside the turn\'s folder.');
			}
			$this->must($target, ['exec', '--interactive', '--user', 'root', $target->container, 'sh', '-c', 'umask 022 && mkdir -p "$(dirname "$1")" && cat > "$1"', 'sh', $folder.'/'.$path], $content, 'The turn\'s files could not be written');
		}
		$this->must($target, ['exec', '--user', 'root', $target->container, 'sh', '-c', 'mkdir -p "$1" && cd "$1" && touch journal.jsonl errors.log exit && chown agent:agent journal.jsonl errors.log exit', 'sh', $folder], null, 'The turn\'s journal could not be made');

		$script = 'folder="$1"; shift; "$@" > "$folder/journal.jsonl" 2> "$folder/errors.log" < /dev/null; echo $? > "$folder/exit"';
		$this->must(
			$target,
			['exec', '--detach', '--user', 'agent', '--workdir', $target->workingDirectory, '--env', $turn->credentialVariable, $target->container, 'sh', '-c', $script, 'sh', $folder, ...$turn->command],
			null,
			'The turn could not be started',
			[$turn->credentialVariable => $turn->credential],
		);
	}

	public function read(EnvironmentTarget $target, string $turnId, int $from): JournalRead
	{
		$folder = $this->folder($turnId);
		$journal = $this->must($target, ['exec', '--user', 'root', $target->container, 'tail', '-c', '+'.($from + 1), $folder.'/journal.jsonl'], null, 'The turn\'s journal could not be read');
		$exit = $this->must($target, ['exec', '--user', 'root', $target->container, 'cat', $folder.'/exit'], null, 'The turn\'s state could not be read');
		$code = trim($exit->output);

		return new JournalRead($journal->output, 1 === preg_match('/^\d+$/', $code) ? (int) $code : null);
	}

	public function clean(EnvironmentTarget $target, string $turnId): void
	{
		$this->hosts->docker($target->hostId, ['exec', '--user', 'root', $target->container, 'rm', '-rf', '--', $this->folder($turnId)], null, 60);
	}

	/**
	 * @param list<string>          $arguments
	 * @param array<string, string> $environment
	 */
	private function must(EnvironmentTarget $target, array $arguments, ?string $input, string $what, array $environment = []): \App\Hosts\Application\Port\DockerResult
	{
		$result = $this->hosts->docker($target->hostId, $arguments, $input, 60, null, $environment);
		if (!$result->succeeded()) {
			throw new \RuntimeException($what.': '.$result->failure());
		}

		return $result;
	}
}
