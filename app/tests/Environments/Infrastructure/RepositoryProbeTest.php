<?php

declare(strict_types=1);

namespace App\Tests\Environments\Infrastructure;

use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\Service;
use App\Environments\Infrastructure\Docker\RepositoryProbe;
use PHPUnit\Framework\TestCase;

/**
 * Protects reading what a clone offers (docs/decisions/2026-12-01-project-tabs.md): every way
 * found is offered, the project's own first; a Makefile of any name make reads is found; a
 * Compose file outside the root is named; a package.json is installed with the manager its lock
 * file names, pnpm only when it declares its manager, and asks for Node when the container lacks
 * it; the services are the Compose file's published ports; the files the project may need are
 * those its Compose file reads inside the clone and those with a template; nothing is invented.
 */
final class RepositoryProbeTest extends TestCase
{
	public function testEveryWayFoundIsOfferedTheProjectsOwnFirst(): void
	{
		$setups = RepositoryProbe::setups("makefile=makefile\nmake=up init stop \ncompose=docker/docker-compose.yml\ntaskfile=Taskfile.yml\ntask=setup dev \n");

		self::assertSame(['make', 'task', 'compose'], array_map(static fn (ProjectSetup $setup): string => $setup->kind, $setups));
		self::assertSame(['make init', 'make up', 'make stop'], [$setups[0]->setup, $setups[0]->start, $setups[0]->stop], 'The usual names, in order of preference');
		self::assertSame('makefile', $setups[0]->file, 'A makefile in lowercase is the one make reads');
		self::assertSame('docker compose --file docker/docker-compose.yml up -d --build', $setups[2]->setup);
		self::assertSame('docker compose --file docker/docker-compose.yml stop', $setups[2]->stop);
	}

	public function testAPackageJsonIsInstalledWithItsManager(): void
	{
		$npm = RepositoryProbe::setups("node=package-lock.json\n")[0];
		self::assertSame(['npm ci', null, null], [$npm->setup, $npm->start, $npm->stop], 'Its servers run in the foreground: no start');

		self::assertNull(RepositoryProbe::setups("node=pnpm-lock.yaml\nmanager=\n")[0]->setup, 'Debian\'s corepack needs the manager declared');
		self::assertStringContainsString('corepack pnpm install --frozen-lockfile', (string) RepositoryProbe::setups("node=pnpm-lock.yaml\nmanager=declared\n")[0]->setup);
		self::assertNull(RepositoryProbe::setups("node=bun.lock\n")[0]->setup, 'No Debian package brings Bun');
	}

	public function testTheFilesOfSecretsAndPrivateFilesMountedIntoAServiceAreNeeded(): void
	{
		$config = [
			'services' => ['app' => ['volumes' => [
				['type' => 'bind', 'source' => '/work/litmind/config/app.local.yml', 'target' => '/app/config/app.yml'],
				['type' => 'bind', 'source' => '/work/litmind/src', 'target' => '/app/src'],
				['type' => 'bind', 'source' => '/work/litmind/public/build.css', 'target' => '/app/build.css'],
				['type' => 'bind', 'source' => '/etc/ssl/private/site.key', 'target' => '/site.key'],
				['type' => 'volume', 'source' => 'data', 'target' => '/data'],
			]]],
			'secrets' => ['db' => ['file' => '/work/litmind/secrets/db_password.txt'], 'from_env' => ['environment' => 'TOKEN'], 'elsewhere' => ['file' => '${HOME}/token']],
			'configs' => ['nginx' => ['file' => '/work/litmind/docker/nginx.conf']],
		];
		$files = RepositoryProbe::candidates("compose=compose.yaml\nservices=".base64_encode((string) json_encode($config))."\n", '/work/litmind');

		self::assertSame(['config/app.local.yml', 'secrets/db_password.txt', 'docker/nginx.conf'], array_map(static fn (NeededFile $file): string => $file->path, $files), 'A folder, a file a build makes, a path outside the clone or given by a variable are not candidates; whether the repository holds each is looked at next');
		self::assertSame('compose.yaml', $files[0]->readBy);
	}

	public function testTheUsualScriptsAreAWayOfTheirOwn(): void
	{
		$scripts = RepositoryProbe::setups("scripts=bin/setup bin/dev \n")[0];
		self::assertSame(['scripts', 'bin/setup', './bin/setup', './bin/dev', null], [$scripts->kind, $scripts->file, $scripts->setup, $scripts->start, $scripts->stop]);
		self::assertSame('./script/server', RepositoryProbe::setups("scripts=script/server \n")[0]->start, 'A project with only a way to start');
	}

	public function testADevContainersCommandsAreReadWhateverTheirForm(): void
	{
		$described = <<<'JSON'
			{
				// What Codespaces runs once the container is made.
				"name": "app", /* a "comment" with quotes */
				"onCreateCommand": ["npm", "ci"],
				"postCreateCommand": { "db": "bin/rails db:prepare", "assets": ["yarn", "build"] },
				"postStartCommand": "bin/dev // not a comment",
				"forwardPorts": [3000],
			}
			JSON;
		$setup = RepositoryProbe::setups("devcontainer=.devcontainer/devcontainer.json\ndescribed=".base64_encode($described)."\n")[0];

		self::assertSame('devcontainer', $setup->kind);
		self::assertSame('npm ci && bin/rails db:prepare && yarn build', $setup->setup, 'In the order a dev container runs them');
		self::assertSame('bin/dev // not a comment', $setup->start, 'A string is left as it is');
		self::assertSame([], RepositoryProbe::setups("devcontainer=.devcontainer.json\ndescribed=".base64_encode('{"image": "php"}')."\n"), 'One that runs nothing offers nothing');
		self::assertSame([], RepositoryProbe::setups("devcontainer=.devcontainer.json\ndescribed=".base64_encode('not json')."\n"));
	}

	public function testEachLanguagesManifestOffersItsOwnInstall(): void
	{
		$offered = static fn (string $output): array => array_map(static fn (ProjectSetup $setup): string => $setup->kind.': '.$setup->setup, RepositoryProbe::setups($output));

		self::assertSame(['composer: composer install --no-interaction'], $offered("composer=composer.json\n"));
		self::assertSame(['python: uv sync'], $offered("python=uv.lock\n"));
		self::assertSame(['python: python3 -m venv .venv && .venv/bin/pip install -r requirements.txt'], $offered("python=requirements.txt\n"));
		self::assertSame(['ruby: bundle install', 'go: go mod download', 'rust: cargo fetch', 'java: ./mvnw -B dependency:go-offline', 'elixir: mix deps.get'], $offered("elixir=mix.exs\njava=mvnw\nrust=Cargo.toml\ngo=go.mod\nruby=Gemfile\n"));
	}

	public function testTheProjectsOwnWayComesBeforeItsLanguagesInstall(): void
	{
		$kinds = array_map(static fn (ProjectSetup $setup): string => $setup->kind, RepositoryProbe::setups("composer=composer.json\nnode=package-lock.json\ncompose=compose.yaml\nscripts=bin/setup \nmakefile=Makefile\nmake=init \n"));

		self::assertSame(['make', 'scripts', 'compose', 'node', 'composer'], $kinds, 'What its authors wrote to set it up wins: it fills the commands when none was given');
	}

	public function testTheComposeFilesPublishedPortsAreItsServices(): void
	{
		$config = ['services' => [
			'nginx' => ['ports' => [['published' => '80', 'target' => 80], ['published' => '443', 'target' => 443]]],
			'redis' => ['ports' => [['host_ip' => '127.0.0.1', 'published' => '6379', 'target' => 6379]]],
			'web' => ['ports' => [['published' => '${WEB_PORT}', 'target' => 80], ['published' => '5353', 'protocol' => 'udp']]],
			'worker' => ['image' => 'php'],
		]];
		$services = RepositoryProbe::services('services='.base64_encode((string) json_encode($config))."\n");

		self::assertSame(['nginx:80', 'nginx:443', 'redis:6379'], array_map(static fn (Service $service): string => $service->key(), $services), 'A port given by a variable, or over UDP, is not read');
		self::assertSame([false, true], [$services[0]->secure, $services[1]->secure], 'HTTPS on 443');
		self::assertTrue($services[2]->local, 'Bound to the container\'s own loopback');
		self::assertSame([], RepositoryProbe::services("services=bm90IGpzb24=\n"), 'A configuration that is not JSON gives nothing');
	}

	public function testTheFilesTheProjectMayNeedAreThoseComposeReadsAndThoseWithATemplate(): void
	{
		$config = ['services' => [
			'php' => ['env_file' => [['path' => '/work/litmind/app/.env', 'required' => true], ['path' => '/work/litmind/app/.env.local', 'required' => false]]],
			'worker' => ['env_file' => [['path' => '/work/litmind/app/.env', 'required' => true], ['path' => '/etc/elsewhere.env', 'required' => true]]],
		]];
		$output = "compose=docker/docker-compose.yml\nservices=".base64_encode((string) json_encode($config))."\ntemplate=app/.env.example\ntemplate=.env.sample\ntemplate=docs/.example\ntemplate=../up.example\n";

		$files = RepositoryProbe::candidates($output, '/work/litmind');

		self::assertSame(['app/.env', '.env'], array_map(static fn (NeededFile $file): string => $file->path, $files), 'Not one marked not required, outside the clone, or with no name');
		self::assertSame(['docker/docker-compose.yml', 'app/.env.example'], [$files[0]->readBy, $files[0]->template], 'Read by the Compose file, with its template');
		self::assertFalse($files[1]->required(), 'A template alone does not make it required');
		self::assertSame(['app/.env'], RepositoryProbe::checked("tracked=x\nmissing=app/.env\n", 'missing'));
	}

	public function testNothingIsInvented(): void
	{
		self::assertSame([], RepositoryProbe::setups("makefile=\nmake=\ncompose=\nnode=\n"));
	}
}
