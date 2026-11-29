<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: run a project's turns with another AI provider, rebuilding its
 * container in the background so the image holds the provider's program. Refused while another
 * step runs.
 */
final readonly class SwitchProviderCommand implements Command
{
	public function __construct(
		public string $project,
		public string $provider,
	) {
	}
}
