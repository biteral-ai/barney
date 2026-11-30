<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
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
 * GitHub's own SSH key is accepted only when its fingerprint is the one GitHub publishes.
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
	private const string GITHUB_FINGERPRINT = 'SHA256:+DiY3wvvV6TuJJhbpZisF/zLDA0zPMSvHdkr4UvCOqU';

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
			ssh-keyscan -T 10 -t ed25519 github.com 2>/dev/null > ~/.ssh/github.candidate
			ssh-keygen -l -E sha256 -f ~/.ssh/github.candidate | awk '{print $2}'
			SH;
		$result = $this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', $script], null, 60, 'The deploy key could not be made');
		if (self::GITHUB_FINGERPRINT !== trim($result->output)) {
			throw new ContainerFailure('GitHub answered with an SSH key that is not the one it publishes ('.trim($result->output).'). Nothing was trusted.');
		}
		$this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'sh', '-c', 'mv ~/.ssh/github.candidate ~/.ssh/known_hosts && cat ~/.ssh/id_ed25519.pub'], null, 30, 'The deploy key could not be read');

		return trim($this->must($spec, ['exec', '--user', 'agent', $spec->containerName, 'cat', '/home/agent/.ssh/id_ed25519.pub'], null, 30, 'The deploy key could not be read')->output);
	}

	public function cloneOrFetch(EnvironmentSpec $spec, ?callable $onOutput = null): string
	{
		$exists = $this->docker($spec, ['exec', '--user', 'agent', $spec->containerName, 'test', '-d', $spec->workingDirectory.'/.git'], null, 30)->succeeded();
		// An existing clone is pointed at the project's repository first: the repository may have been
		// changed (moved, renamed) since it was cloned. The address goes in as an argument, never as
		// part of the script.
		$arguments = $exists
			? ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', 'git remote set-url origin "$1" && git fetch --prune origin && git merge --ff-only @{u}', 'sh', $spec->repository]
			: ['exec', '--user', 'agent', '--workdir', '/work', $spec->containerName, 'git', 'clone', '--progress', $spec->repository, $spec->workingDirectory];
		$result = $this->docker($spec, $arguments, null, 1800, $onOutput);
		if (!$result->succeeded()) {
			$why = $result->failure();
			if (str_contains($why, 'Permission denied') || str_contains($why, 'Repository not found')) {
				$why = 'GitHub refused the deploy key. Add it to the repository (read-only) and try again. '.$why;
			}
			throw new ContainerFailure($why);
		}

		return trim($result->output."\n".$result->errorOutput);
	}

	public function suggestCommands(EnvironmentSpec $spec): array
	{
		$script = <<<'SH'
			targets=""
			test -f Makefile && targets=$(grep -oE '^(init|setup|install|bootstrap|start|up|run|dev):' Makefile | tr -d ':' | tr '\n' ' ')
			compose=""
			for file in compose.yaml compose.yml docker-compose.yaml docker-compose.yml docker/docker-compose.yml; do test -f "$file" && compose="$file" && break; done
			echo "targets=$targets"
			echo "compose=$compose"
			SH;
		$result = $this->docker($spec, ['exec', '--user', 'agent', '--workdir', $spec->workingDirectory, $spec->containerName, 'sh', '-c', $script], null, 30);
		if (!$result->succeeded()) {
			return ['setup' => null, 'start' => null];
		}
		preg_match('/^targets=(.*)$/m', $result->output, $targets);
		preg_match('/^compose=(.*)$/m', $result->output, $compose);

		return ProjectCommands::suggest(array_values(array_filter(explode(' ', trim($targets[1] ?? '')), static fn (string $target): bool => '' !== $target)), trim($compose[1] ?? ''));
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
