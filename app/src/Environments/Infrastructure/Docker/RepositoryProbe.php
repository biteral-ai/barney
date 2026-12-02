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
 * A Makefile, a Taskfile and a justfile offer their targets with the usual names; the usual
 * scripts (`bin/setup`, `script/bootstrap`, `bin/dev`...) are a way of their own, and so is a dev
 * container's description, whose commands are read, not run (Barney's container is not the one it
 * describes); each language's manifest offers its own tool's install, by the lock file beside it
 * (Composer, uv, Poetry, pipenv or pip in a `.venv`, Bundler, Go, Cargo, Maven or Gradle, Mix);
 * a Compose file
 * brings its services up, builds them first for the setup and stops them; a package.json is
 * installed with the package manager its lock file names: npm, or pnpm and yarn through corepack
 * when it declares its `packageManager` (Debian's corepack cannot fetch today's pnpm or yarn
 * otherwise). A package.json gives no start or stop command: its servers run in the foreground,
 * and a start command must bring the services up and end. Bun, which no Debian package provides,
 * gives no command. Whether the image holds the program a command calls is looked at once the
 * commands are chosen (EnvironmentSteps, ProgramPackages), whatever way they come from.
 *
 * The services are the Compose file's published ports, as `docker compose config` normalises them
 * (its variables left as written: a port given by one is not read); a port bound to the
 * container's own loopback is marked local. The configuration is read up to 2 MB. A Compose file
 * that Compose itself refuses is said, with Compose's own words (composeUnread()): its services
 * and the files it reads are then unknown, not none.
 *
 * The files the project needs that the repository may not hold (docs/decisions/2026-12-01-private-
 * files.md): those its Compose file reads (`env_file`, unless marked not required; the files of
 * its `secrets` and `configs`; a single file mounted into a service whose name is one a
 * repository leaves out), and those a template in the repository stands for (`app/.env.example`, `.env.sample` for `.env`), at most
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
	 * Run in the clone with templates' paths as arguments: for each that is a regular file of at
	 * most `$0` bytes, a `text=<path>` line then its contents in base64 on the next.
	 */
	public const string TEMPLATES = <<<'SH'
		most=$0
		for file in "$@"; do
			if test -f "$file" && test ! -L "$file" && test "$(wc -c < "$file")" -le "$most"; then
				printf 'text=%s\n' "$file"
				base64 -w0 -- "$file"
				printf '\n'
			fi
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
		git ls-files -- '*.example' '*.sample' 2>/dev/null | head -n 100 | sed 's/^/template=/'
		services=""
		unread=""
		if test -n "$compose"; then
			if unread=$(docker compose --file "$compose" config --quiet --no-interpolate 2>&1); then
				unread=""
				services=$(docker compose --file "$compose" config --format json --no-interpolate 2>/dev/null | head -c 2000000 | base64 -w0)
			else
				unread=$(printf '%s' "$unread" | tail -c 2000 | base64 -w0)
			fi
		fi
		# The usual scripts, when they can be run; a dev container's description (up to 200 kB); each
		# language's own manifest, with the lock file that says which tool installs it.
		scripts=$(for file in bin/setup script/setup script/bootstrap bin/dev script/server bin/server; do test -f "$file" && test -x "$file" && printf '%s ' "$file"; done)
		devcontainer=$(first .devcontainer/devcontainer.json .devcontainer.json)
		described=""
		test -n "$devcontainer" && described=$(head -c 200000 "$devcontainer" | base64 -w0)
		composer=$(first composer.json)
		python=$(first uv.lock poetry.lock Pipfile.lock requirements.txt pyproject.toml)
		ruby=$(first Gemfile)
		go=$(first go.mod)
		rust=$(first Cargo.toml)
		java=$(first mvnw gradlew pom.xml build.gradle build.gradle.kts)
		elixir=$(first mix.exs)
		echo "makefile=$makefile"
		echo "make=$make"
		echo "taskfile=$taskfile"
		echo "task=$task"
		echo "justfile=$justfile"
		echo "just=$just"
		echo "compose=$compose"
		echo "node=$node"
		echo "manager=$manager"
		echo "scripts=$scripts"
		echo "devcontainer=$devcontainer"
		echo "described=$described"
		echo "composer=$composer"
		echo "python=$python"
		echo "ruby=$ruby"
		echo "go=$go"
		echo "rust=$rust"
		echo "java=$java"
		echo "elixir=$elixir"
		echo "services=$services"
		echo "unread=$unread"
		SH;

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
		$scripts = self::scripts($list('scripts'));
		if (null !== $scripts) {
			$setups[] = $scripts;
		}
		if ('' !== $read('devcontainer')) {
			$described = self::devcontainer($read('devcontainer'), $read('described'));
			if (null !== $described) {
				$setups[] = $described;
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
			$setup = match (true) {
				\in_array($lock, ['package-lock.json', 'npm-shrinkwrap.json'], true) => 'npm ci',
				'none' === $lock => 'npm install',
				'pnpm-lock.yaml' === $lock && $declared => 'COREPACK_ENABLE_DOWNLOAD_PROMPT=0 corepack pnpm install --frozen-lockfile',
				'yarn.lock' === $lock && $declared => 'COREPACK_ENABLE_DOWNLOAD_PROMPT=0 corepack yarn install',
				default => null,
			};
			$setups[] = new ProjectSetup('node', 'package.json', $setup, null, null);
		}
		// Each language's own install, by the file that asks for it. No start: what runs a project
		// of these is its own to say.
		$installs = [
			'composer' => ['composer.json' => 'composer install --no-interaction'],
			'python' => [
				'uv.lock' => 'uv sync',
				'poetry.lock' => 'poetry install --no-interaction',
				'Pipfile.lock' => 'pipenv sync --dev',
				'requirements.txt' => 'python3 -m venv .venv && .venv/bin/pip install -r requirements.txt',
				'pyproject.toml' => 'python3 -m venv .venv && .venv/bin/pip install -e .',
			],
			'ruby' => ['Gemfile' => 'bundle install'],
			'go' => ['go.mod' => 'go mod download'],
			'rust' => ['Cargo.toml' => 'cargo fetch'],
			'java' => [
				'mvnw' => './mvnw -B dependency:go-offline',
				'gradlew' => './gradlew --no-daemon dependencies',
				'pom.xml' => 'mvn -B dependency:go-offline',
				'build.gradle' => 'gradle --no-daemon dependencies',
				'build.gradle.kts' => 'gradle --no-daemon dependencies',
			],
			'elixir' => ['mix.exs' => 'mix deps.get'],
		];
		foreach ($installs as $kind => $files) {
			$file = $read($kind);
			if (isset($files[$file])) {
				$setups[] = new ProjectSetup($kind, $file, $files[$file], null, null);
			}
		}
		// In the order the project's own way wins.
		usort($setups, static fn (ProjectSetup $a, ProjectSetup $b): int => array_search($a->kind, ProjectSetup::KINDS, true) <=> array_search($b->kind, ProjectSetup::KINDS, true));

		return $setups;
	}

	/**
	 * The usual scripts found (`bin/setup`, `script/setup`, `script/bootstrap` to set up; `bin/dev`,
	 * `script/server`, `bin/server` to start), as a way of their own.
	 *
	 * @param list<string> $found
	 */
	private static function scripts(array $found): ?ProjectSetup
	{
		$first = static function (array $wanted) use ($found): ?string {
			foreach ($wanted as $script) {
				if (\in_array($script, $found, true)) {
					return $script;
				}
			}

			return null;
		};
		$setup = $first(['bin/setup', 'script/setup', 'script/bootstrap']);
		$start = $first(['bin/dev', 'script/server', 'bin/server']);
		if (null === $setup && null === $start) {
			return null;
		}

		return new ProjectSetup('scripts', $setup ?? (string) $start, null === $setup ? null : './'.$setup, null === $start ? null : './'.$start, null);
	}

	/**
	 * A dev container's description (`devcontainer.json`, JSON with comments) as a way of its own:
	 * what it runs once the container is made sets the project up (`onCreateCommand`,
	 * `updateContentCommand`, `postCreateCommand`, in that order), what it runs at each start
	 * starts it (`postStartCommand`). Read, not run: Barney's container is not the one it describes.
	 */
	private static function devcontainer(string $file, string $encoded): ?ProjectSetup
	{
		$described = json_decode(self::withoutComments((string) base64_decode($encoded, true)), true);
		if (!\is_array($described)) {
			return null;
		}
		$command = static function (string ...$names) use ($described): ?string {
			$parts = [];
			foreach ($names as $name) {
				$given = $described[$name] ?? null;
				// A command line, its words, or several by name (run side by side there; one after the other here).
				$lines = \is_string($given) ? [$given] : (\is_array($given) && array_is_list($given) ? [implode(' ', array_filter($given, \is_string(...)))] : (\is_array($given) ? array_map(static fn (mixed $each): string => \is_array($each) ? implode(' ', array_filter($each, \is_string(...))) : (\is_string($each) ? $each : ''), array_values($given)) : []));
				foreach ($lines as $line) {
					if ('' !== trim($line)) {
						$parts[] = trim($line);
					}
				}
			}
			$joined = implode(' && ', $parts);

			return '' === $joined || mb_strlen($joined) > 1000 ? null : $joined;
		};
		$setup = $command('onCreateCommand', 'updateContentCommand', 'postCreateCommand');
		$start = $command('postStartCommand');

		return null === $setup && null === $start ? null : new ProjectSetup('devcontainer', $file, $setup, $start, null);
	}

	/**
	 * JSON with its `//` and block comments and its trailing commas taken out, strings left as they are.
	 */
	private static function withoutComments(string $json): string
	{
		$plain = '';
		$length = \strlen($json);
		for ($at = 0; $at < $length; ++$at) {
			$character = $json[$at];
			if ('"' === $character) {
				$end = $at + 1;
				while ($end < $length && '"' !== $json[$end]) {
					$end += '\\' === $json[$end] ? 2 : 1;
				}
				$plain .= substr($json, $at, $end - $at + 1);
				$at = $end;
			} elseif ('/' === $character && '/' === ($json[$at + 1] ?? '')) {
				$end = strpos($json, "\n", $at);
				$at = false === $end ? $length : $end - 1;
			} elseif ('/' === $character && '*' === ($json[$at + 1] ?? '')) {
				$end = strpos($json, '*/', $at + 2);
				$at = false === $end ? $length : $end + 1;
			} else {
				$plain .= $character;
			}
		}

		return (string) preg_replace('/,(\s*[}\]])/', '$1', $plain);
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
	 * Why the Compose file could not be read, in Compose's own words, from what SCRIPT printed;
	 * null when it was read, or when there is none.
	 */
	public static function composeUnread(string $output): ?string
	{
		$encoded = 1 === preg_match('/^unread=(.*)$/m', $output, $match) ? trim($match[1]) : '';
		$words = trim((string) base64_decode($encoded, true));

		return '' === $words ? null : mb_scrub($words);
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
		// A path of the Compose file inside the clone, as the clone names it; null for any other.
		$inClone = static fn (mixed $path): ?string => \is_string($path) && '' !== $compose && !str_contains($path, '$') && str_starts_with($path, $workingDirectory.'/') ? substr($path, \strlen($workingDirectory) + 1) : null;
		foreach (self::composeServices($output) as $service) {
			$envFiles = \is_array($service) && \is_array($service['env_file'] ?? null) ? $service['env_file'] : [];
			foreach ($envFiles as $envFile) {
				$path = $inClone(\is_array($envFile) ? ($envFile['path'] ?? null) : $envFile);
				if (null !== $path && (!\is_array($envFile) || false !== ($envFile['required'] ?? true))) {
					$add($path, $compose, null);
				}
			}
			// A single file mounted into a service, when its name is one a repository leaves out:
			// missing, Docker would make a folder in its place and the service would not start.
			foreach (\is_array($service) && \is_array($service['volumes'] ?? null) ? $service['volumes'] : [] as $volume) {
				$path = \is_array($volume) && 'bind' === ($volume['type'] ?? null) ? $inClone($volume['source'] ?? null) : null;
				if (null !== $path && NeededFile::looksPrivate($path)) {
					$add($path, $compose, null);
				}
			}
		}
		// The files its secrets and configs are read from.
		foreach (['secrets', 'configs'] as $section) {
			foreach (self::composeSection($output, $section) as $entry) {
				$path = \is_array($entry) ? $inClone($entry['file'] ?? null) : null;
				if (null !== $path) {
					$add($path, $compose, null);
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
	 * What TEMPLATES printed: each template's text by its path.
	 *
	 * @return array<string, string>
	 */
	public static function templates(string $output): array
	{
		$texts = [];
		$lines = explode("\n", $output);
		foreach ($lines as $index => $line) {
			if (str_starts_with($line, 'text=')) {
				$text = base64_decode($lines[$index + 1] ?? '', true);
				if (false !== $text) {
					$texts[substr($line, 5)] = $text;
				}
			}
		}

		return $texts;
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
		return self::composeSection($output, 'services');
	}

	/**
	 * One section of the Compose file (`services`, `secrets`, `configs`), as `docker compose config`
	 * printed it.
	 *
	 * @return array<array-key, mixed>
	 */
	private static function composeSection(string $output, string $section): array
	{
		$encoded = 1 === preg_match('/^services=(.*)$/m', $output, $match) ? trim($match[1]) : '';
		$config = json_decode((string) base64_decode($encoded, true), true);

		return \is_array($config) && \is_array($config[$section] ?? null) ? $config[$section] : [];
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
