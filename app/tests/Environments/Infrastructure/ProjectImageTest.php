<?php

declare(strict_types=1);

namespace App\Tests\Environments\Infrastructure;

use App\Environments\Infrastructure\Docker\ProjectImage;
use PHPUnit\Framework\TestCase;

/**
 * Protects the project image's base promises: Docker with Compose under both names, an
 * unprivileged agent user, and the project's own Docker as the container's first process.
 */
final class ProjectImageTest extends TestCase
{
	public function testTheImageHoldsWhatProjectsExpect(): void
	{
		$recipe = ProjectImage::dockerfile(['jq']);

		self::assertStringContainsString('docker-compose-plugin', $recipe);
		self::assertStringContainsString('exec docker compose', $recipe);
		self::assertStringContainsString('useradd --create-home --shell /bin/bash agent', $recipe);
		self::assertStringContainsString('exec dockerd', $recipe);
		self::assertStringContainsString('--no-install-recommends jq &&', $recipe);
	}
}
