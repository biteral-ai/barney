<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application port: how a program is installed: the checksum its publisher gives for
 * a release, the release Barney was last tested with, and the Dockerfile lines that install it,
 * checked against that checksum.
 */
interface ProgramRelease
{
	/**
	 * The checksum the program's publisher gives for this release, for the image to check.
	 *
	 * @throws \RuntimeException when the release cannot be found
	 */
	public function releaseChecksum(string $version): string;

	/**
	 * The version Barney was last tested with: what a new provider pins.
	 */
	public function testedVersion(): string;

	/**
	 * The lines of a Dockerfile that install this release, checked against its checksum.
	 */
	public function imageInstructions(string $version, string $checksum): string;
}
