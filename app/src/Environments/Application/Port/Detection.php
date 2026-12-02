<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\Service;

/**
 * Environments, Application: what a look at the clone found (ProjectContainers::detect()): the
 * ways the repository offers to set it up, in the order the project's own way wins, the
 * services its Compose file publishes, the files the project needs that the repository does
 * not hold (`files`; those the clone holds now, `present`).
 *
 * When the Compose file could not be read, `composeUnread` holds Compose's own words: `services`
 * and the files it reads are then unknown, not none.
 */
final readonly class Detection
{
	/**
	 * @param list<ProjectSetup> $setups
	 * @param list<Service>      $services
	 * @param list<NeededFile>   $files
	 * @param list<string>       $present
	 */
	public function __construct(
		public array $setups,
		public array $services = [],
		public array $files = [],
		public array $present = [],
		public ?string $composeUnread = null,
	) {
	}
}
