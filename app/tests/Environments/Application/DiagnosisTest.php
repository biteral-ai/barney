<?php

declare(strict_types=1);

namespace App\Tests\Environments\Application;

use App\Environments\Application\Diagnosis\Diagnosis;
use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\Problem;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects what Barney says about a step that stopped (docs/decisions/2026-12-01-saying-why.md):
 * each cause it knows is recognised in what the real tool prints, with what it is about (the file,
 * the program, the image) and the lines that show it; what it does not know is said to be unknown,
 * with the end of the output, never guessed.
 */
final class DiagnosisTest extends KernelTestCase
{
	/**
	 * @param list<string> $expected each as `kind:subject`
	 */
	#[DataProvider('outputs')]
	public function testTheCauseIsRecognisedInWhatTheToolPrinted(string $output, array $expected, int $exitCode = 1, bool $timedOut = false): void
	{
		$problems = self::getContainer()->get(Diagnosis::class)->of('setup', $output, new CommandRun($exitCode, $output, $timedOut));

		self::assertSame($expected, array_map(static fn (Problem $problem): string => $problem->key(), $problems));
		foreach ($problems as $problem) {
			self::assertNotSame('', $problem->evidence, 'Every cause shows the lines that say so');
		}
	}

	/**
	 * @return iterable<string, array{0: string, 1: list<string>, 2?: int, 3?: bool}>
	 */
	public static function outputs(): iterable
	{
		yield 'Compose misses the env file it reads (Litmind, as it failed)' => [<<<'OUT'
			$ make init
			docker compose --file docker/docker-compose.yml --env-file app/.env up -d --build
			time="2026-12-01T13:12:26Z" level=warning msg="service \"php-rank-maintenance-worker\": deploy.mode: deploy.mode is only honored in Swarm mode"
			time="2026-12-01T13:12:26Z" level=warning msg="service \"php-service-bus-worker-user-events\": deploy.mode: deploy.mode is only honored in Swarm mode"
			env file /work/litmind-web/app/.env not found: stat /work/litmind-web/app/.env: no such file or directory
			make: *** [makefile:23: init] Error 1
			OUT, ['missing-file:app/.env'], 2];
		yield 'a script reads a file no repository holds' => ["cp: cannot stat 'x'\ncat: config/secrets.local.yml: No such file or directory\n", ['missing-file:config/secrets.local.yml']];
		yield 'a file a build merely did not make is not one to hand over' => ["cat: build/output.css: No such file or directory\n", ['unknown:']];
		yield 'make calls a program the image lacks' => ["mkcert -install\nmake: mkcert: No such file or directory\nmake: *** [makefile:41: certificates] Error 127\n", ['missing-program:mkcert'], 2];
		yield 'a shell does' => ["sh: 1: composer: not found\n", ['missing-program:composer'], 127];
		yield 'bash does' => ["bin/setup: line 4: bundle: command not found\n", ['missing-program:bundle'], 127];
		yield 'the command wants root, and says what for' => ["$ sudo apt-get install -y libvips-dev imagemagick\nsh: 1: sudo: not found\n", ['needs-root:libvips-dev imagemagick'], 127];
		yield 'apt without root' => ["E: Could not open lock file /var/lib/dpkg/lock-frontend - open (13: Permission denied)\nE: Unable to acquire the dpkg frontend lock (/var/lib/dpkg/lock-frontend), are you root?\n", ['needs-root:']];
		yield 'a private image' => ["Error response from daemon: pull access denied for acme/internal-api, repository does not exist or may require 'docker login': denied: requested access to the resource is denied\n", ['registry-login:acme/internal-api']];
		yield 'a registry of one\'s own' => ["Error response from daemon: Head \"https://ghcr.io/v2/acme/worker/manifests/latest\": unauthorized\n failed to solve: unauthorized: authentication required\n", ['registry-login:ghcr.io/acme/worker']];
		yield 'Docker Hub has had enough' => ["toomanyrequests: You have reached your unauthenticated pull rate limit. https://www.docker.com/increase-rate-limit\n", ['pull-limit:']];
		yield 'npm is refused' => ["npm error code E401\nnpm error 401 Unauthorized - GET https://npm.pkg.github.com/download/@acme/ui/1.2.0/abc - unauthenticated\n", ['package-login:.npmrc']];
		yield 'Composer is refused' => ["  [Composer\\Downloader\\TransportException]\n  Could not authenticate against repo.packagist.com\n", ['package-login:auth.json']];
		yield 'a variable the Compose file requires' => ["error while interpolating services.app.environment.SECRET: required variable APP_SECRET is missing a value: set it\n", ['missing-variable:APP_SECRET']];
		yield 'Elasticsearch on a host not prepared for it' => ["bootstrap check failure [1] of [1]: max virtual memory areas vm.max_map_count [65530] is too low, increase to at least [262144]\n", ['host-setting:vm.max_map_count']];
		yield 'a watcher out of watches' => ["Error: ENOSPC: System limit for number of file watchers reached, watch '/work/app/src'\n", ['host-setting:fs.inotify.max_user_watches']];
		yield 'the disk is full' => ["failed to register layer: write /usr/lib/x86_64-linux-gnu/libLLVM.so: no space left on device\n", ['out-of-disk:']];
		yield 'killed for memory' => ["Building assets...\nKilled\n", ['out-of-memory:'], 137];
		yield 'the inner Docker is down' => ["Cannot connect to the Docker daemon at unix:///var/run/docker.sock. Is the docker daemon running?\n", ['docker-down:']];
		yield 'it never ended, waiting on a question' => ["Installing...\nDo you want to continue? [y/N]\nIt did not end within 60 minutes.\n", ['timed-out:'], 124, true];
		yield 'a submodule in another private repository' => ["Cloning into '/work/app/vendor/shared'...\ngit@github.com: Permission denied (publickey).\nfatal: Could not read from remote repository.\nfatal: clone of 'git@github.com:acme/shared.git' into submodule path '/work/app/vendor/shared' failed\n", ['key-refused:git@github.com:acme/shared.git']];
		yield 'two causes at once are both said' => ["env file /work/app/.env not found\nsh: 1: jq: not found\n", ['missing-file:.env', 'missing-program:jq']];
		yield 'something Barney does not know' => ["  Problem 1\n    - Root composer.json requires php ^8.5 but your php version (8.4.11) does not satisfy that requirement.\nmake: *** [makefile:23: init] Error 2\n", ['unknown:'], 2];
	}

	public function testTheEvidenceIsTheLinesThatSaySoNotTheWarningsAroundThem(): void
	{
		$output = str_repeat("time=\"2026-12-01T13:12:26Z\" level=warning msg=\"deploy.mode is only honored in Swarm mode\"\n", 40)."env file /work/litmind-web/app/.env not found: stat /work/litmind-web/app/.env: no such file or directory\nmake: *** [makefile:23: init] Error 1\n";

		$problem = self::getContainer()->get(Diagnosis::class)->of('setup', $output)[0];

		self::assertStringContainsString('env file /work/litmind-web/app/.env not found', $problem->evidence);
		self::assertLessThanOrEqual(3, substr_count($problem->evidence, "\n") + 1, 'Not forty warnings and then the line that matters');
	}

	public function testATerminalsColoursAndRedrawnLinesAreReadAsTheirText(): void
	{
		$output = "\e[31msh: 1: \e[1mcomposer\e[0m: not found\e[0m\nProgress 10%\rProgress 100%\n";

		$problems = self::getContainer()->get(Diagnosis::class)->of('setup', $output);

		self::assertSame('missing-program:composer', $problems[0]->key());
		self::assertStringNotContainsString("\e", $problems[0]->evidence);
	}
}
