<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: how a project's services are reached from outside
 * (docs/decisions/2026-12-01-project-tabs.md): for each, by its key (`name:port`), exposed or not,
 * the names it answers to and whether over HTTPS; one service added by the owner and those added
 * before taken away. With `rebuild`, a change is applied at once: the container is rebuilt in the
 * background, its clone and setup kept. Refused while a step runs, and the rebuild while an
 * agent's turn runs.
 */
final readonly class ChooseServicesCommand implements Command
{
	/**
	 * @param array<string, array{exposed: bool, names: list<string>, secure: bool}> $choices
	 * @param array{name: string, port: int, names: list<string>, secure: bool}|null $added
	 * @param list<string>                                                           $removed
	 */
	public function __construct(
		public string $project,
		public array $choices,
		public ?array $added = null,
		public array $removed = [],
		public bool $rebuild = false,
	) {
	}
}
