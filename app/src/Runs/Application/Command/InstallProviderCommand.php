<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Runs, Application: the provider wizard's install: the projects named switch to the provider
 * (each environment rebuilt with its program), then the provider is checked in the first of them
 * whose repository is cloned. All of them or none.
 */
final readonly class InstallProviderCommand implements Command
{
	/**
	 * @param list<string> $projects project keys
	 */
	public function __construct(
		public string $provider,
		public array $projects,
	) {
	}
}
