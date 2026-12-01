<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\Service;

/**
 * Environments, Application: what a look at the clone found (ProjectContainers::detect()): the
 * ways the repository offers to set it up, in the order the project's own way wins, and the
 * services its Compose file publishes.
 */
final readonly class Detection
{
	/**
	 * @param list<ProjectSetup> $setups
	 * @param list<Service>      $services
	 */
	public function __construct(
		public array $setups,
		public array $services = [],
	) {
	}
}
