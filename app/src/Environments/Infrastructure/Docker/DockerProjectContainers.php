<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\Detection;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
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

	public function create(EnvironmentSpec $spec, ?callable $onOutput = null): void
	{
		// The build's own progress goes to whoever follows the step: a long build is seen to be alive.
		$this->must($spec, ['build', '--progress', 'plain', '--tag', $spec->imageName, '-'], ProjectImage::dockerfile($spec->packages, $spec->providerImage), 1800, 'The image could not be built', $onOutput);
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
		foreach ($spec->limits as $limit) {
			$run[] = '--ulimit';
			$run[] = $limit;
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

	public function cloneOrFetch(EnvironmentSpec $spec, string $knownHosts, ?callable $onOutput = null): string
	{
		// The one server trusted: the line goes in as an argument, never as part of the script.
		$this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', 'mkdir -p ~/.ssh && chmod 700 ~/.ssh && printf \'%s\\n\' "$1" > ~/.ssh/known_hosts', 'sh', $knownHosts], null, 30, 'The repository\'s server could not be trusted');
		$exists = $this->docker($spec, ['exec', '--user', 'agent', $spec->containerName, 'test', '-d', $spec->workingDirectory.'/.git'], null, 30)->succeeded();
		// An existing clone is pointed at the project's repository first: the repository may have been
		// changed (moved, renamed) since it was cloned. A repository still empty has nothing to merge. The address goes in as an argument, never as
		// part of the script.
		$arguments = $exists
			? ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', 'git remote set-url origin "$1" && git fetch --prune origin && if git rev-parse --quiet --verify @{u} >/dev/null; then git merge --ff-only @{u}; fi', 'sh', $spec->repository]
			: ['exec', '--user', 'agent', '--workdir', '/work', $spec->containerName, 'git', 'clone', '--progress', '--', $spec->repository, $spec->workingDirectory];
		$result = $this->docker($spec, $arguments, null, 1800, $onOutput);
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
		$result = $this->docker($spec, ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', RepositoryProbe::SCRIPT], null, 60);

		if (!$result->succeeded()) {
			return new Detection([]);
		}
		$files = [];
		$present = [];
		$candidates = RepositoryProbe::candidates($result->output, $spec->workingDirectory);
		if ([] !== $candidates) {
			// The paths go in as arguments, never as part of the script.
			$check = $this->docker($spec, ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', RepositoryProbe::CHECK, 'sh', ...array_map(static fn (NeededFile $file): string => $file->path, $candidates)], null, 60);
			if ($check->succeeded()) {
				$tracked = RepositoryProbe::checked($check->output, 'tracked');
				$present = RepositoryProbe::checked($check->output, 'present');
				$files = array_values(array_filter($candidates, static fn (NeededFile $file): bool => !\in_array($file->path, $tracked, true)));
			}
		}

		return new Detection(RepositoryProbe::setups($result->output), RepositoryProbe::services($result->output), $files, $present);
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

	public function run(EnvironmentSpec $spec, string $command, int $timeoutSeconds, ?callable $onOutput = null): CommandRun
	{
		$output = '';
		$result = $this->docker($spec, ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', $command.' 2>&1'], null, $timeoutSeconds, static function (string $chunk) use (&$output, $onOutput): void {
			$output .= $chunk;
			if (null !== $onOutput) {
				$onOutput($chunk);
			}
		});
		if (126 <= $result->exitCode && '' === $output && '' !== trim($result->errorOutput)) {
			throw new ContainerFailure($result->failure());
		}

		return new CommandRun($result->exitCode, $output.$result->errorOutput);
	}

	public function isRunning(EnvironmentSpec $spec): ?bool
	{
		$result = $this->docker($spec, ['container', 'inspect', '--format', '{{.State.Running}}', $spec->containerName], null, 30);

		return $result->succeeded() ? 'true' === trim($result->output) : null;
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
	 * @param list<string>                  $arguments
	 * @param (callable(string): void)|null $onOutput
	 */
	private function docker(EnvironmentSpec $spec, array $arguments, ?string $input, int $timeout, ?callable $onOutput = null): DockerResult
	{
		return $this->hosts->docker($spec->hostId, $arguments, $input, $timeout, $onOutput);
	}

	/**
	 * @param list<string> $arguments
	 */
	private function must(EnvironmentSpec $spec, array $arguments, ?string $input, int $timeout, string $what, ?callable $onOutput = null): DockerResult
	{
		$result = $this->docker($spec, $arguments, $input, $timeout, $onOutput);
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
