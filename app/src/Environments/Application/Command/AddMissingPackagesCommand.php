<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: add to a project's environment the Debian packages its chosen
 * commands need (Node for a package.json), rebuilding its container in the background, the clone
 * and its setup kept. Refused while another step runs or an agent's turn runs.
 */
final readonly class AddMissingPackagesCommand implements Command
{
	public function __construct(
		public string $project,
	) {
	}
}
