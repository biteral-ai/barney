<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: add Debian packages to a project's environment (what a command of
 * its setup lacked, or wanted to install as root), rebuilding its container in the background,
 * the clone and its setup kept. Refused while another step runs or an agent's turn runs.
 */
final readonly class AddPackagesCommand implements Command
{
	/**
	 * @param list<string> $packages
	 */
	public function __construct(
		public string $project,
		public array $packages,
	) {
	}
}
