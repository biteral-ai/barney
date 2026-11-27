<?php

declare(strict_types=1);

namespace App\Tests\Environments\Infrastructure;

use App\Environments\Infrastructure\Docker\ProjectCommands;
use PHPUnit\Framework\TestCase;

/**
 * Protects the guess of a project's setup and start commands: the project's own Makefile wins,
 * then its Compose file, and nothing is invented when the repository has neither.
 */
final class ProjectCommandsTest extends TestCase
{
	public function testTheMakefileWins(): void
	{
		self::assertSame(['setup' => 'make init', 'start' => 'make start'], ProjectCommands::suggest(['start', 'init'], 'compose.yaml'));
	}

	public function testACompositionFileOutsideTheRootIsNamed(): void
	{
		self::assertSame(
			['setup' => 'docker compose --file docker/docker-compose.yml up -d --build', 'start' => 'docker compose --file docker/docker-compose.yml up -d'],
			ProjectCommands::suggest([], 'docker/docker-compose.yml'),
		);
	}

	public function testNothingIsInvented(): void
	{
		self::assertSame(['setup' => null, 'start' => null], ProjectCommands::suggest([], ''));
	}
}
