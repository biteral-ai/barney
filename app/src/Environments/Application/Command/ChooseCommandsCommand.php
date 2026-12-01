<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: the project's setup, start and stop commands, taken from one of the
 * ways its repository offers (`from`, a kind such as `make`) or the owner's own (`custom`), as the
 * owner left them. Refused while a step runs.
 */
final readonly class ChooseCommandsCommand implements Command
{
	public function __construct(
		public string $project,
		public string $from,
		public ?string $setupCommand,
		public ?string $startCommand,
		public ?string $stopCommand,
	) {
	}
}
