<?php

declare(strict_types=1);

namespace App\Tests\Environments\Application;

use App\Environments\Application\Diagnosis\CommandPrograms;
use PHPUnit\Framework\TestCase;

/**
 * Protects what Barney looks for in the image before a setup runs: the programs the commands call
 * by name, and nothing a command does not call (a path of the repository, a variable, a shell's
 * own word), so it never says a program is missing that was never asked for.
 */
final class CommandProgramsTest extends TestCase
{
	public function testTheProgramsACommandCallsByNameAreFound(): void
	{
		self::assertSame(['make'], CommandPrograms::of('make init'));
		self::assertSame(['composer', 'npm', 'docker', 'tee'], CommandPrograms::of("composer install --no-interaction && npm ci\ncd app; docker compose up -d | tee log", null));
		self::assertSame(['corepack'], CommandPrograms::of('COREPACK_ENABLE_DOWNLOAD_PROMPT=0 corepack pnpm install --frozen-lockfile'));
		self::assertSame(['mise', 'bundle'], CommandPrograms::of('mise install', 'RAILS_ENV=development bundle exec rails s', null));
	}

	public function testWhatIsNotAProgramToLookForIsLeftOut(): void
	{
		self::assertSame([], CommandPrograms::of('./bin/setup', 'bin/dev', '$RUNNER build', 'export A=1; cd app && test -f x || exit 1', null));
	}

	public function testACommandThatAsksToBeRootIsTold(): void
	{
		self::assertTrue(CommandPrograms::wantRoot('make init', 'sudo -E apt-get install -y jq'));
		self::assertSame(['apt-get'], CommandPrograms::of('sudo -E apt-get install -y jq'), 'What it runs as root is still a program');
		self::assertFalse(CommandPrograms::wantRoot('echo sudo is not here', null));
	}
}
