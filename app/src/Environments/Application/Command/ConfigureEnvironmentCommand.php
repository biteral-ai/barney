<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: describe a project's environment, or change its description.
 */
final readonly class ConfigureEnvironmentCommand implements Command
{
	/**
	 * @param list<string> $packages
	 * @param list<string> $limits
	 */
	public function __construct(
		public string $project,
		public string $host,
		public string $repository,
		public array $packages = [],
		public array $limits = [],
		public ?string $setupCommand = null,
		public ?string $startCommand = null,
		public ?string $provider = null,
	) {
	}
}
