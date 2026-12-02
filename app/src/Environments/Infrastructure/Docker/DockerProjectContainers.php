<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\Detection;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Port\StepFollower;
use App\Environments\Domain\Environment\HostKey;
use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\SshAddress;
use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\WorkHosts;

/**
 * Environments, Infrastructure: project containers with Docker on the work host, through the
 * Hosts context's WorkHosts port (Docker over SSH).
 *
 * The container runs under the `sysbox-runc` runtime, so the project's own Docker runs inside it
 * without privileges; it holds three named volumes (the inner Docker at /var/lib/docker, which
 * Sysbox then never copies; the clone at /work; the agent's home), so recreating it loses nothing.
 * Its first process is the inner Docker daemon: the container lives exactly as long as that
 * daemon, and Docker restarts it unless it was stopped on purpose.
 *
 * The repository is reached over SSH trusting one key only, the one its hosting publishes or the
 * one the owner confirmed (docs/decisions/2026-12-01-repository-hostings.md), written to the
 * agent's known_hosts before each clone or fetch.
 *
 * What a step runs in the container (the clone, the fetch, the project's commands) runs in a
 * process group of its own whose number is kept in GROUP_FILE: at the time limit, on a stop, or
 * when its worker went away, the whole group is ended there (endLeftover()), since cutting the
 * Docker client alone leaves the command running. The start command is the one thing left running
 * on purpose (start()): detached, in a group of its own (`/tmp/barney-start/pid`), ended by the
 * stop step and by the next start.
 */
final readonly class DockerProjectContainers implements ProjectContainers
{
	public const string RUNTIME = 'sysbox-runc';

	/**
	 * How many processes and threads a project's container may hold, its own Docker's containers
	 * included: plenty for a project's services, and a runaway one (or a fork bomb) stops there
	 * instead of taking the host and every other project down with it.
	 */
	public const int PROCESSES = 16384;

	/** In the container: the number of the process group a step's command runs in, empty when none does. */
	private const string GROUP_FILE = '/tmp/barney-step.pid';

	/** `$0` is GROUP_FILE, `$@` the command: the group's leader writes its number, runs the command, and empties the file once it ended. */
	private const string GROUP_RUN = 'echo $$ > "$0"; "$@"; code=$?; : > "$0"; exit $code';

	/** Asks the group GROUP_FILE (`$1`) names to stop, then stops what is left of it two seconds later. Run as `agent`: only the agent's own processes can be signalled. */
	private const string GROUP_END = 'group=$(cat "$1" 2>/dev/null); case "$group" in ""|*[!0-9]*) exit 0;; esac; : > "$1"; /bin/kill -TERM -- "-$group" 2>/dev/null || exit 0; sleep 2; /bin/kill -KILL -- "-$group" 2>/dev/null; exit 0';

	/**
	 * Writes one private file (`$2`, its contents on the standard input) in the clone (`$1`):
	 * refused when it would land outside the clone or inside `.git` (a link in the repository
	 * could lead there), or when the repository holds a file of its own at that path.
	 */
	private const string PRIVATE_FILE_WRITE = <<<'SH'
		set -e
		work=$(realpath -m -- "$1")
		target=$(realpath -m -- "$1/$2")
		case "$target" in "$work"/.git|"$work"/.git/*) echo "It would land inside .git." >&2; exit 3 ;; "$work"/*) ;; *) echo "It would land outside the clone." >&2; exit 3 ;; esac
		if git -C "$work" ls-files --error-unmatch -- "$2" >/dev/null 2>&1; then echo "The repository has a file of its own there." >&2; exit 4; fi
		mkdir -p -- "$(dirname -- "$target")"
		cat > "$target"
		SH;

	/**
	 * Keeps the private files' paths (`$2`...) in the clone's (`$1`) `.git/info/exclude`, in a
	 * block of Barney's own, so git never sees them; the files that block named before and that
	 * are no longer given are deleted, if inside the clone.
	 */
	private const string PRIVATE_FILES_LIST = <<<'SH'
		set -e
		work=$(realpath -m -- "$1")
		shift
		test -d "$work/.git" || exit 0
		exclude="$work/.git/info/exclude"
		mkdir -p "$work/.git/info"
		touch "$exclude"
		begin='# barney: private files'
		end='# barney: end'
		sed -n "/^$begin\$/,/^$end\$/p" "$exclude" | grep '^/' | while IFS= read -r line; do
			path=${line#/}
			kept=no
			for wanted in "$@"; do test "$wanted" = "$path" && kept=yes; done
			if test "$kept" = no; then
				target=$(realpath -m -- "$work/$path")
				case "$target" in "$work"/.git|"$work"/.git/*) ;; "$work"/*) rm -f -- "$target" ;; esac
			fi
		done
		others=$(sed "/^$begin\$/,/^$end\$/d" "$exclude")
		{
			if test -n "$others"; then printf '%s\n' "$others"; fi
			if test $# -gt 0; then
				printf '%s\n' "$begin"
				for path in "$@"; do printf '/%s\n' "$path"; done
				printf '%s\n' "$end"
			fi
		} > "$exclude.barney"
		mv "$exclude.barney" "$exclude"
		SH;

	public function __construct(private WorkHosts $hosts)
	{
	}

	public function create(EnvironmentSpec $spec, ?StepFollower $follower = null): void
	{
		// The build's own progress goes to whoever follows the step: a long build is seen to be alive.
		// Cutting the client (its time limit, a stop) cancels the build on the host.
		$this->must($spec, ['build', '--progress', 'plain', '--tag', $spec->imageName, '-'], ProjectImage::dockerfile($spec->packages, $spec->providerImage), 1800, 'The image could not be built', $follower);
		foreach ($spec->volumes as $volume) {
			$this->must($spec, ['volume', 'create', '--label', 'barney.project='.$spec->projectKey, $volume], null, 60, 'A volume could not be made');
		}
		// A network of its own: a project's services are not reachable from another project's.
		$network = self::network($spec->projectKey);
		if (!$this->docker($spec, ['network', 'inspect', $network], null, 30)->succeeded()) {
			$this->must($spec, ['network', 'create', '--label', 'barney.project='.$spec->projectKey, $network], null, 30, 'The network could not be made');
		}
		$this->docker($spec, ['rm', '--force', $spec->containerName], null, 120);

		$run = ['run', '--detach', '--name', $spec->containerName, '--hostname', $spec->projectKey,
			'--runtime', self::RUNTIME, '--restart', 'unless-stopped', '--network', $network,
			'--pids-limit', (string) self::PROCESSES,
			'--label', 'barney.project='.$spec->projectKey,
			'--volume', $spec->volumes['docker'].':/var/lib/docker',
			'--volume', $spec->volumes['work'].':/work',
			'--volume', $spec->volumes['home'].':/home/agent'];
		// What the whole container may use (memory, processors), and its ulimits.
		foreach ($spec->limits as $limit) {
			[$name, $value] = explode('=', $limit, 2);
			$run[] = match ($name) {
				'memory' => '--memory',
				'cpus' => '--cpus',
				default => '--ulimit',
			};
			$run[] = \in_array($name, ['memory', 'cpus'], true) ? $value : $limit;
		}
		// The services exposed without names, each on its own port of the work host
		// (docs/decisions/2026-12-01-project-tabs.md); those with names go through the host's proxy.
		foreach ($spec->published as $port) {
			$run[] = '--publish';
			$run[] = $port['host'].':'.$port['container'];
		}
		$run[] = $spec->imageName;
		$this->must($spec, $run, null, 120, 'The container could not be started');

		for ($try = 0; $try < 60; ++$try) {
			if ($this->docker($spec, ['exec', $spec->containerName, 'docker', 'info', '--format', '{{.ServerVersion}}'], null, 30)->succeeded()) {
				return;
			}
			if (null !== $follower && !$follower->goesOn()) {
				throw new ContainerFailure('It was stopped before the project\'s own Docker answered.');
			}
			usleep(1_000_000);
		}
		$logs = $this->docker($spec, ['logs', '--tail', '30', $spec->containerName], null, 30);
		throw new ContainerFailure('The project\'s own Docker did not start within a minute: '.$logs->failure());
	}

	public function deployKey(EnvironmentSpec $spec): string
	{
		$script = <<<'SH'
			set -e
			mkdir -p ~/.ssh && chmod 700 ~/.ssh
			test -f ~/.ssh/id_ed25519 || ssh-keygen -q -t ed25519 -N '' -C "barney-$(hostname)" -f ~/.ssh/id_ed25519
			cat ~/.ssh/id_ed25519.pub
			SH;

		return trim($this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', $script], null, 60, 'The deploy key could not be made')->output);
	}

	public function readHostKey(EnvironmentSpec $spec, SshAddress $server): HostKey
	{
		// The server and its port go in as arguments, never as part of the script.
		$script = <<<'SH'
			for type in ed25519 ecdsa rsa; do
				line=$(ssh-keyscan -T 10 -p "$2" -t "$type" -- "$1" 2>/dev/null | grep -v '^#' | head -n 1)
				if [ -n "$line" ]; then printf '%s\n' "$line"; exit 0; fi
			done
			exit 1
			SH;
		$result = $this->docker($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', $script, 'sh', $server->host, (string) $server->port], null, 60);
		if (!$result->succeeded()) {
			throw new ContainerFailure($server->host.' did not answer on port '.$server->port.' with an SSH key.');
		}
		// `server type key`: the server's name first, as known_hosts keeps it.
		$parts = explode(' ', trim($result->output));
		try {
			return new HostKey($parts[1] ?? '', $parts[2] ?? '');
		} catch (\InvalidArgumentException) {
			throw new ContainerFailure($server->host.' answered with something that is not an SSH key.');
		}
	}

	public function cloneOrFetch(EnvironmentSpec $spec, string $knownHosts, ?StepFollower $follower = null): string
	{
		// The one server trusted: the line goes in as an argument, never as part of the script.
		$this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', 'mkdir -p ~/.ssh && chmod 700 ~/.ssh && printf \'%s\\n\' "$1" > ~/.ssh/known_hosts', 'sh', $knownHosts], null, 30, 'The repository\'s server could not be trusted');
		$exists = $this->docker($spec, ['exec', '--user', 'agent', $spec->containerName, 'test', '-d', $spec->workingDirectory.'/.git'], null, 30)->succeeded();
		// An existing clone is pointed at the project's repository first: the repository may have been
		// changed (moved, renamed) since it was cloned. A repository still empty has nothing to merge. The address goes in as an argument, never as
		// part of the script.
		$result = $exists
			? $this->inGroup($spec, $spec->workingDirectory, ['sh', '-c', 'git remote set-url origin "$1" && git fetch --prune origin && if git rev-parse --quiet --verify @{u} >/dev/null; then git merge --ff-only @{u}; fi', 'sh', $spec->repository], 1800, $follower)
			: $this->inGroup($spec, '/work', ['git', 'clone', '--progress', '--', $spec->repository, $spec->workingDirectory], 1800, $follower);
		if (!$result->succeeded()) {
			$why = $result->failure();
			if (str_contains($why, 'Host key verification failed')) {
				$why = 'The repository\'s server answered with another key than the one trusted for it. Nothing was cloned. '.$why;
			} elseif (str_contains($why, 'Permission denied') || str_contains($why, 'Repository not found')) {
				$why = 'The repository\'s server refused the deploy key. Add it to the repository (read-only) and try again. '.$why;
			}
			throw new ContainerFailure($why);
		}

		return trim($result->output."\n".$result->errorOutput);
	}

	public function detect(EnvironmentSpec $spec): Detection
	{
		$result = $this->must($spec, ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', RepositoryProbe::SCRIPT], null, 60, 'The clone could not be looked at');

		$files = [];
		$present = [];
		$candidates = RepositoryProbe::candidates($result->output, $spec->workingDirectory);
		if ([] !== $candidates) {
			// The paths go in as arguments, never as part of the script.
			$check = $this->must($spec, ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', RepositoryProbe::CHECK, 'sh', ...array_map(static fn (NeededFile $file): string => $file->path, $candidates)], null, 60, 'The files the project needs could not be looked for');
			$tracked = RepositoryProbe::checked($check->output, 'tracked');
			$present = RepositoryProbe::checked($check->output, 'present');
			$files = array_values(array_filter($candidates, static fn (NeededFile $file): bool => !\in_array($file->path, $tracked, true)));
			// What each template holds, to start its file from: the repository's own text, read by size first.
			$templated = array_values(array_filter(array_map(static fn (NeededFile $file): ?string => $file->template, $files), static fn (?string $template): bool => null !== $template));
			if ([] !== $templated) {
				$read = $this->docker($spec, ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', RepositoryProbe::TEMPLATES, (string) NeededFile::MAX_TEMPLATE_BYTES, ...$templated], null, 60);
				$texts = $read->succeeded() ? RepositoryProbe::templates($read->output) : [];
				$files = array_map(static fn (NeededFile $file): NeededFile => $file->startingFrom($texts[(string) $file->template] ?? null), $files);
			}
		}

		return new Detection(RepositoryProbe::setups($result->output), RepositoryProbe::services($result->output), $files, $present, RepositoryProbe::composeUnread($result->output));
	}

	public function lacking(EnvironmentSpec $spec, array $programs): array
	{
		if ([] === $programs) {
			return [];
		}
		// The names go in as arguments, never as part of the script.
		$result = $this->must($spec, ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', 'for program in "$@"; do command -v -- "$program" >/dev/null 2>&1 || printf \'%s\\n\' "$program"; done', 'sh', ...$programs], null, 60, 'The programs the commands call could not be looked for');

		return array_values(array_intersect($programs, array_map('trim', explode("\n", $result->output))));
	}

	public function writePrivateFiles(EnvironmentSpec $spec, array $files): void
	{
		// Those put there before and no longer kept go first, and every one is kept out of git
		// before it is written. Paths go in as arguments; contents only on the standard input.
		$this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', self::PRIVATE_FILES_LIST, 'sh', $spec->workingDirectory, ...array_map('strval', array_keys($files))], null, 60, 'The private files could not be listed in the clone');
		foreach ($files as $path => $contents) {
			$this->must($spec, ['exec', '--interactive', '--user', 'agent', $spec->containerName, 'sh', '-c', self::PRIVATE_FILE_WRITE, 'sh', $spec->workingDirectory, (string) $path], $contents, 60, 'The private file '.$path.' could not be put in the clone');
		}
	}

	public function run(EnvironmentSpec $spec, string $command, int $timeoutSeconds, ?StepFollower $follower = null): CommandRun
	{
		// Everything the command prints, errors included, comes on one stream, whatever it is made
		// of (several commands, several lines): what is left on the other is the Docker client's own.
		$result = $this->inGroup($spec, $spec->workingDirectory, ['sh', '-c', "exec 2>&1\n".$command], $timeoutSeconds, $follower);
		// 125: Docker could not run it at all (no such container, not running); 255: the host did not answer.
		if (!$result->cut() && \in_array($result->exitCode, [125, 255], true) && '' !== trim($result->errorOutput)) {
			throw new ContainerFailure('The container could not be reached: '.$result->failure());
		}

		return new CommandRun($result->exitCode, $result->output, $result->timedOut, $result->stopped);
	}

	public function start(EnvironmentSpec $spec, string $command, int $watchSeconds, ?StepFollower $follower = null): CommandRun
	{
		$folder = \dirname(self::START_LOG);
		$this->endStarted($spec);
		$this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', 'mkdir -p "$1" && : > "$1/log" && : > "$1/exit" && : > "$1/pid"', 'sh', $folder], null, 60, 'The start command could not be prepared');
		// Detached, in a group of its own: its leader writes the group's number, runs the command with
		// everything it prints in `log`, and writes its exit code once it ended.
		$this->must($spec, ['exec', '--detach', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'setsid', 'sh', '-c', 'echo $$ > "$0/pid"; sh -c "$1" > "$0/log" 2>&1 < /dev/null; echo $? > "$0/exit"', $folder, $command], null, 60, 'The start command could not be started');

		$output = '';
		$read = 0;
		$until = microtime(true) + $watchSeconds;
		do {
			usleep(1_000_000);
			// The exit code first, then what was printed since: with the code, the log read after it is whole.
			$seen = $this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', 'printf "%s\\n" "$(cat "$1/exit")"; tail -c +"$2" "$1/log" | head -c 65536', 'sh', $folder, (string) ($read + 1)], null, 60, 'The start command could not be followed');
			$newline = strpos($seen->output, "\n");
			$code = false === $newline ? '' : trim(substr($seen->output, 0, $newline));
			$printed = false === $newline ? '' : substr($seen->output, $newline + 1);
			if ('' !== $printed) {
				$read += \strlen($printed);
				$output = substr($output.$printed, -DockerResult::FOLLOWED_BYTES);
				$follower?->heard($printed);
			}
			if (1 === preg_match('/^\d+$/D', $code) && \strlen($printed) < 65536) {
				return new CommandRun((int) $code, $output);
			}
			if (null !== $follower && !$follower->goesOn()) {
				$this->endStarted($spec);

				return new CommandRun(143, $output, stopped: true);
			}
		} while (microtime(true) < $until);

		return new CommandRun(0, $output, keptRunning: true);
	}

	public function endStarted(EnvironmentSpec $spec): void
	{
		$this->docker($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', self::GROUP_END, 'sh', \dirname(self::START_LOG).'/pid'], null, 60);
	}

	public function endLeftover(EnvironmentSpec $spec): void
	{
		$this->docker($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', self::GROUP_END, 'sh', self::GROUP_FILE], null, 60);
	}

	public function remove(string $hostId, string $projectKey, string $containerName, string $imageName, array $volumes): void
	{
		$steps = [
			['container', $containerName, ['rm', '--force', '--volumes', $containerName]],
			['network', self::network($projectKey), ['network', 'rm', self::network($projectKey)]],
			['image', $imageName, ['image', 'rm', '--force', $imageName]],
		];
		foreach ($volumes as $volume) {
			$steps[] = ['volume', $volume, ['volume', 'rm', '--force', $volume]];
		}
		$failures = [];
		foreach ($steps as [$what, $name, $arguments]) {
			$result = $this->hosts->docker($hostId, $arguments, null, 120);
			// Gone already is fine: removing again after a failure halfway must work.
			if (!$result->succeeded() && 1 !== preg_match('/no such|not found/i', $result->failure())) {
				$failures[] = 'the '.$what.' '.$name.': '.$result->failure();
			}
		}
		if ([] !== $failures) {
			throw new ContainerFailure('Could not remove '.implode('; ', $failures));
		}
	}

	/**
	 * Runs a command in the container as `agent`, in a process group of its own (GROUP_RUN); cut
	 * at its time limit or by its follower, the group is ended in the container.
	 *
	 * @param list<string> $command
	 */
	private function inGroup(EnvironmentSpec $spec, string $workingDirectory, array $command, int $timeout, ?StepFollower $follower): DockerResult
	{
		$result = $this->docker($spec, ['exec', '--user', 'agent', '--workdir', $workingDirectory, $spec->containerName, 'setsid', '--wait', 'sh', '-c', self::GROUP_RUN, self::GROUP_FILE, ...$command], null, $timeout, $follower);
		if ($result->cut()) {
			$this->endLeftover($spec);
		}

		return $result;
	}

	/**
	 * @param list<string> $arguments
	 */
	private function docker(EnvironmentSpec $spec, array $arguments, ?string $input, int $timeout, ?StepFollower $follower = null): DockerResult
	{
		return $this->hosts->docker($spec->hostId, $arguments, $input, $timeout, null === $follower ? null : $follower->heard(...), [], null === $follower ? null : $follower->goesOn(...));
	}

	/**
	 * @param list<string> $arguments
	 */
	private function must(EnvironmentSpec $spec, array $arguments, ?string $input, int $timeout, string $what, ?StepFollower $follower = null): DockerResult
	{
		$result = $this->docker($spec, $arguments, $input, $timeout, $follower);
		if (!$result->succeeded()) {
			throw new ContainerFailure($what.': '.$result->failure());
		}

		return $result;
	}

	/**
	 * The network of one project's container, `barney-<key>-net`.
	 */
	public static function network(string $projectKey): string
	{
		return 'barney-'.$projectKey.'-net';
	}
}
