<?php

declare(strict_types=1);

namespace App\Projects\Application\Port;

use App\Projects\Application\Query\ProjectView;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Projects, Application port: the one project the person is looking at.
 *
 * The interface never shows data from two projects at once (owner, 2026-11-27): every page
 * that lists or shows anything asks this port for the project and scopes its query to it. Other
 * contexts reach it through this port, never through the session.
 */
interface CurrentProject
{
	/**
	 * The project chosen, or null when none is (opening Barney at its root chooses none) or the
	 * chosen one is gone.
	 */
	public function get(): ?ProjectView;

	/**
	 * Makes this project the current one.
	 *
	 * @throws NotFound when it does not exist
	 */
	public function choose(ProjectId $id): void;

	/**
	 * Leaves no project chosen.
	 */
	public function clear(): void;
}
