<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Docker;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\WorkHosts;
use App\Providers\Application\Query\PreparedTurn;
use App\Runs\Application\Port\JournalRead;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;

/**
 * Runs, Infrastructure: turns in a project's container, through Hosts' WorkHosts.
 *
 * A turn's folder is `/barney/turns/<turn>/`, made by root: the files Barney gives the turn are only
 * readable by the agent. Only the journal (`journal.jsonl`), the program's error output, its exit
 * code and the number of its process group (`pid`) are the agent's to write. The program starts
 * detached (`docker exec --detach`), as `agent`, in the clone, in a process group of its own
 * (`setsid`), so stopping it stops whatever it started too; the credential reaches it as one
 * environment variable named in the command (`--env NAME`) whose value only the Docker client
 * holds, so it appears in no command line on either machine.
 *
 * Reading takes the exit code before the journal, in one call: when the code is there, the journal
 * read after it is whole, so the program's last lines are never missed.
 */
final readonly class DockerTurnRunner implements TurnRunner
{
	private const string ROOT = '/barney/turns';

	/** What is kept of the program's error output when it is read: its end. */
	private const int ERRORS_BYTES = 2000;

	public function __construct(private WorkHosts $hosts)
	{
	}

	public function folder(string $turnId): string
	{
		if (1 !== preg_match('/^[a-z0-9-]{1,64}$/D', $turnId)) {
			throw new \InvalidArgumentException('A turn id is lowercase letters, digits and dashes.');
		}

		return self::ROOT.'/'.$turnId;
	}

	public function start(EnvironmentTarget $target, string $turnId, TurnFiles $files, PreparedTurn $turn): void
	{
		$folder = $this->folder($turnId);
		foreach ($files->files as $path => $content) {
			if (1 !== preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$#D', $path) || str_contains($path, '..')) {
				throw new \InvalidArgumentException('A turn file path must stay inside the turn\'s folder.');
			}
			$this->must($target, ['exec', '--interactive', '--user', 'root', $target->container, 'sh', '-c', 'umask 022 && mkdir -p "$(dirname "$1")" && cat > "$1"', 'sh', $folder.'/'.$path], $content, 'The turn\'s files could not be written');
		}
		$this->must($target, ['exec', '--user', 'root', $target->container, 'sh', '-c', 'mkdir -p "$1" && cd "$1" && touch journal.jsonl errors.log exit pid && chown agent:agent journal.jsonl errors.log exit pid', 'sh', $folder], null, 'The turn\'s journal could not be made');

		// The group's leader writes its number first, then runs the program; `exit` is written only
		// once the program has ended (not when the group is stopped).
		$group = 'echo $$ > "$0/pid"; "$@" > "$0/journal.jsonl" 2> "$0/errors.log" < /dev/null; echo $? > "$0/exit"';
		$this->must(
			$target,
			['exec', '--detach', '--user', 'agent', '--workdir', $target->workingDirectory, '--env', $turn->credentialVariable, $target->container, 'setsid', 'sh', '-c', $group, $folder, ...$turn->command],
			null,
			'The turn could not be started',
			[$turn->credentialVariable => $turn->credential],
		);
	}

	public function read(EnvironmentTarget $target, string $turnId, int $from, int $maxBytes): JournalRead
	{
		$folder = $this->folder($turnId);
		$script = 'printf "%s\n" "$(cat "$1/exit")"; tail -c +"$2" "$1/journal.jsonl" | head -c "$3"';
		$result = $this->must($target, ['exec', '--user', 'root', $target->container, 'sh', '-c', $script, 'sh', $folder, (string) ($from + 1), (string) max(1, $maxBytes)], null, 'The turn\'s journal could not be read');
		$newline = strpos($result->output, "\n");
		$code = false === $newline ? '' : trim(substr($result->output, 0, $newline));
		$journal = false === $newline ? '' : substr($result->output, $newline + 1);

		return new JournalRead($journal, 1 === preg_match('/^\d+$/D', $code) ? (int) $code : null);
	}

	public function errors(EnvironmentTarget $target, string $turnId): string
	{
		$result = $this->hosts->docker($target->hostId, ['exec', '--user', 'root', $target->container, 'tail', '-c', (string) self::ERRORS_BYTES, $this->folder($turnId).'/errors.log'], null, 60);

		return $result->succeeded() ? trim($result->output) : '';
	}

	/**
	 * Asks the program's whole process group to stop, then stops what is left of it two seconds
	 * later. Run as `agent`: whatever number the agent may have written in `pid`, only the agent's
	 * own processes can be signalled.
	 */
	public function stop(EnvironmentTarget $target, string $turnId): void
	{
		$script = 'group=$(cat "$1/pid" 2>/dev/null); case "$group" in ""|*[!0-9]*) exit 0;; esac; /bin/kill -TERM -- "-$group" 2>/dev/null || exit 0; sleep 2; /bin/kill -KILL -- "-$group" 2>/dev/null; exit 0';
		$this->hosts->docker($target->hostId, ['exec', '--user', 'agent', $target->container, 'sh', '-c', $script, 'sh', $this->folder($turnId)], null, 60);
	}

	public function clean(EnvironmentTarget $target, string $turnId): void
	{
		$this->hosts->docker($target->hostId, ['exec', '--user', 'root', $target->container, 'rm', '-rf', '--', $this->folder($turnId)], null, 60);
	}

	/**
	 * @param list<string>          $arguments
	 * @param array<string, string> $environment
	 */
	private function must(EnvironmentTarget $target, array $arguments, ?string $input, string $what, array $environment = []): DockerResult
	{
		$result = $this->hosts->docker($target->hostId, $arguments, $input, 60, null, $environment);
		if (!$result->succeeded()) {
			throw new \RuntimeException($what.': '.$result->failure());
		}

		return $result;
	}
}
