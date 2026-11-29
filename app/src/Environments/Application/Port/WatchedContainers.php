<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application port: the project containers whose figures are worth reading, as the
 * database says now (read afresh on every call, for a process that runs for hours).
 * An environment only described has no container yet and is left out.
 */
interface WatchedContainers
{
	/**
	 * @return list<WatchedContainer>
	 */
	public function all(): array;
}
