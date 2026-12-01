<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\Service;

/**
 * Environments, Infrastructure: the look at a clone that finds the ways it offers to set the
 * project up, and the commands each suggests, for the owner to choose and adjust
 * (docs/decisions/2026-12-01-project-tabs.md).
 *
 * A Makefile, a Taskfile and a justfile offer their targets with the usual names; a Compose file
 * brings its services up, builds them first for the setup and stops them; a package.json is
 * installed with the package manager its lock file names: npm, or pnpm and yarn through corepack
 * when it declares its `packageManager` (Debian's corepack cannot fetch today's pnpm or yarn
 * otherwise). A package.json gives no start or stop command: its servers run in the foreground,
 * and a start command must bring the services up and end. Bun, which no Debian package provides,
 * gives no command. Where the container lacks npm or corepack, the setup names the packages that
 * bring it.
 *
 * The services are the Compose file's published ports, as `docker compose config` normalises them
 * (its variables left as written: a port given by one is not read); a port bound to the
 * container's own loopback is marked local. The configuration is read up to 2 MB.
 *
 * The files the project needs that the repository may not hold (docs/decisions/2026-12-01-private-
 * files.md): those its Compose file reads (`env_file`, unless marked not required), and those a
 * template in the repository stands for (`app/.env.example`, `.env.sample` for `.env`), at most
 * MAX_TEMPLATES of them. CHECK, run with their paths, tells which the repository holds (then they
 * are not needed) and which the clone holds now.
 */
final class RepositoryProbe
{
	public const array SETUP_NAMES = ['init', 'setup', 'install', 'bootstrap'];

	public const array START_NAMES = ['start', 'up', 'run', 'dev'];

	public const array STOP_NAMES = ['stop', 'down'];

	public const array TEMPLATE_ENDINGS = ['.example', '.sample'];

	public const int MAX_TEMPLATES = 100;

	/**
	 * Run in the clone with the paths of the files the project may need as arguments (never in the
	 * script): one `tracked=`, `present=` or `missing=` line for each.
	 */
	public const string CHECK = <<<'SH'
		for file in "$@"; do
			if git ls-files --error-unmatch -- "$file" >/dev/null 2>&1; then echo "tracked=$file"
			elif test -e "$file"; then echo "present=$file"
			else echo "missing=$file"; fi
		done
		SH;

	/**
	 * Run in the clone as the agent: one `name=value` line for each thing setups() reads. Task and
	 * just list their own tasks and recipes, so a Taskfile's includes and a justfile's parameters
	 * are read as they mean.
	 */
	public const string SCRIPT = <<<'SH'
		names='init|setup|install|bootstrap|start|up|run|dev|stop|down'
		first() { for file in "$@"; do test -f "$file" && echo "$file" && return; done; }
		makefile=$(first GNUmakefile makefile Makefile)
		make=""
		test -n "$makefile" && make=$(grep -oE "^($names):" "$makefile" | tr -d ':' | tr '\n' ' ')
		taskfile=$(first Taskfile.yml Taskfile.yaml taskfile.yml taskfile.yaml Taskfile.dist.yml Taskfile.dist.yaml taskfile.dist.yml taskfile.dist.yaml)
		task=""
		test -n "$taskfile" && command -v task >/dev/null 2>&1 && task=$(task --list-all --silent 2>/dev/null | grep -xE "$names" | tr '\n' ' ')
		justfile=$(first justfile Justfile .justfile)
		just=""
		test -n "$justfile" && command -v just >/dev/null 2>&1 && just=$(just --summary 2>/dev/null | tr ' ' '\n' | grep -xE "$names" | tr '\n' ' ')
		compose=$(first compose.yaml compose.yml docker-compose.yaml docker-compose.yml docker/compose.yaml docker/compose.yml docker/docker-compose.yaml docker/docker-compose.yml)
		node=""
		manager=""
		if test -f package.json; then
			node=$(first package-lock.json npm-shrinkwrap.json pnpm-lock.yaml yarn.lock bun.lock bun.lockb)
			test -n "$node" || node=none
			grep -q '"packageManager"' package.json && manager=declared
		fi
		programs=""
		for program in npm corepack; do command -v "$program" >/dev/null 2>&1 && programs="$programs $program"; done
		git ls-files -- '*.example' '*.sample' 2>/dev/null | head -n 100 | sed 's/^/template=/'
		services=""
		test -n "$compose" && services=$(docker compose --file "$compose" config --format json --no-interpolate 2>/dev/null | head -c 2000000 | base64 -w0)
		echo "makefile=$makefile"
		echo "make=$make"
		echo "taskfile=$taskfile"
		echo "task=$task"
		echo "justfile=$justfile"
		echo "just=$just"
		echo "compose=$compose"
		echo "node=$node"
		echo "manager=$manager"
		echo "programs=$programs"
		echo "services=$services"
		SH;

	/**
	 * The Debian packages that bring each program a package.json's setup runs.
	 */
	private const array PACKAGES = [
		'npm' => ['nodejs', 'npm'],
		'corepack' => ['nodejs', 'node-corepack'],
	];

	/**
	 * The ways the clone offers, from what SCRIPT printed, in the order the project's own way wins.
	 *
	 * @return list<ProjectSetup>
	 */
	public static function setups(string $output): array
	{
		$read = static function (string $name) use ($output): string {
			return 1 === preg_match('/^'.$name.'=(.*)$/m', $output, $match) ? trim($match[1]) : '';
		};
		$list = static fn (string $name): array => array_values(array_filter(explode(' ', $read($name)), static fn (string $item): bool => '' !== $item));

		$setups = [];
		foreach (['make' => 'makefile', 'task' => 'taskfile', 'just' => 'justfile'] as $runner => $file) {
			if ('' !== $read($file)) {
				$names = $list($runner);
				$setups[] = new ProjectSetup($runner, $read($file), self::first($runner, self::SETUP_NAMES, $names), self::first($runner, self::START_NAMES, $names), self::first($runner, self::STOP_NAMES, $names));
			}
		}
		$compose = $read('compose');
		if ('' !== $compose) {
			$command = 'docker compose'.(\in_array($compose, ['compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'], true) ? '' : ' --file '.$compose);
			$setups[] = new ProjectSetup('compose', $compose, $command.' up -d --build', $command.' up -d', $command.' stop');
		}
		$lock = $read('node');
		if ('' !== $lock) {
			$declared = 'declared' === $read('manager');
			[$program, $setup] = match (true) {
				\in_array($lock, ['package-lock.json', 'npm-shrinkwrap.json'], true) => ['npm', 'npm ci'],
				'none' === $lock => ['npm', 'npm install'],
				'pnpm-lock.yaml' === $lock && $declared => ['corepack', 'COREPACK_ENABLE_DOWNLOAD_PROMPT=0 corepack pnpm install --frozen-lockfile'],
				'yarn.lock' === $lock && $declared => ['corepack', 'COREPACK_ENABLE_DOWNLOAD_PROMPT=0 corepack yarn install'],
				default => [null, null],
			};
			$packages = null === $program || \in_array($program, $list('programs'), true) ? [] : self::PACKAGES[$program];
			$setups[] = new ProjectSetup('node', 'package.json', $setup, null, null, $packages);
		}

		return $setups;
	}

	/**
	 * The Compose file's services that publish a port, from what SCRIPT printed.
	 *
	 * @return list<Service>
	 */
	public static function services(string $output): array
	{
		$services = [];
		foreach (self::composeServices($output) as $name => $service) {
			$name = strtolower((string) $name);
			if (!\is_array($service) || !\is_array($service['ports'] ?? null) || 1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,39}$/D', $name)) {
				continue;
			}
			foreach ($service['ports'] as $port) {
				$published = \is_array($port) ? ($port['published'] ?? null) : null;
				if (!\is_array($port) || 'udp' === ($port['protocol'] ?? 'tcp') || !\is_scalar($published) || 1 !== preg_match('/^[0-9]{1,5}$/D', (string) $published) || (int) $published < 1 || (int) $published > 65535) {
					continue;
				}
				$local = \in_array($port['host_ip'] ?? '', ['127.0.0.1', '::1', 'localhost'], true);
				$services[$name.':'.$published] = new Service($name, (int) $published, secure: \in_array((int) $published, [443, 8443], true), found: true, local: $local);
			}
		}

		return array_values($services);
	}

	/**
	 * The files the project may need that the repository may not hold, from what SCRIPT printed:
	 * those the Compose file reads (inside the clone, at `$workingDirectory`), then those a
	 * template stands for; a path that is not a clean one is passed over.
	 *
	 * @return list<NeededFile>
	 */
	public static function candidates(string $output, string $workingDirectory): array
	{
		$compose = 1 === preg_match('/^compose=(.*)$/m', $output, $match) ? trim($match[1]) : '';
		$found = [];
		$add = static function (string $path, ?string $readBy, ?string $template) use (&$found): void {
			try {
				$file = new NeededFile($path, $readBy, $template);
			} catch (\InvalidArgumentException) {
				return;
			}
			$found[$file->path] = isset($found[$file->path]) ? $found[$file->path]->with($file) : $file;
		};
		foreach (self::composeServices($output) as $service) {
			$envFiles = \is_array($service) && \is_array($service['env_file'] ?? null) ? $service['env_file'] : [];
			foreach ($envFiles as $envFile) {
				$path = \is_array($envFile) ? ($envFile['path'] ?? null) : $envFile;
				$required = !\is_array($envFile) || false !== ($envFile['required'] ?? true);
				if ($required && '' !== $compose && \is_string($path) && str_starts_with($path, $workingDirectory.'/')) {
					$add(substr($path, \strlen($workingDirectory) + 1), $compose, null);
				}
			}
		}
		preg_match_all('/^template=(.+)$/m', $output, $templates);
		foreach (\array_slice($templates[1], 0, self::MAX_TEMPLATES) as $template) {
			$template = trim($template);
			foreach (self::TEMPLATE_ENDINGS as $ending) {
				if (str_ends_with($template, $ending) && !str_ends_with($template, '/'.$ending) && $template !== $ending) {
					$add(substr($template, 0, -\strlen($ending)), null, $template);
				}
			}
		}

		return array_values($found);
	}

	/**
	 * What CHECK printed for the paths given: `tracked`, `present` or `missing`, each a list.
	 *
	 * @return list<string>
	 */
	public static function checked(string $output, string $state): array
	{
		preg_match_all('/^'.preg_quote($state, '/').'=(.+)$/m', $output, $paths);

		return array_values(array_map('trim', $paths[1]));
	}

	/**
	 * The Compose file's services, as `docker compose config` printed them.
	 *
	 * @return array<array-key, mixed>
	 */
	private static function composeServices(string $output): array
	{
		$encoded = 1 === preg_match('/^services=(.*)$/m', $output, $match) ? trim($match[1]) : '';
		$config = json_decode((string) base64_decode($encoded, true), true);

		return \is_array($config) && \is_array($config['services'] ?? null) ? $config['services'] : [];
	}

	/**
	 * @param list<string> $wanted in order of preference
	 * @param list<string> $found
	 */
	private static function first(string $runner, array $wanted, array $found): ?string
	{
		foreach ($wanted as $name) {
			if (\in_array($name, $found, true)) {
				return $runner.' '.$name;
			}
		}

		return null;
	}
}
