<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application port: whether an agent's turn is running in a project's container
 * now (answered by the Runs context). Rebuilding the container or running the project's setup
 * would pull it from under the agent, so neither starts while one runs.
 */
interface TurnsInProgress
{
	public function isRunning(string $projectKey): bool;
}
