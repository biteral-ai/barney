<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: trust the key read from the server of a project's repository (a
 * server of the owner's own), the one whose fingerprint the owner compared, and clone the
 * repository with it in the background. Refused when the key read since is another, or while
 * another step runs.
 */
final readonly class TrustHostKeyCommand implements Command
{
	public function __construct(
		public string $project,
		public string $fingerprint,
	) {
	}
}
