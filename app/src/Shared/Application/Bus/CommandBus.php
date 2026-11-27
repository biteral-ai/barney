<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application port: sends a command to its single handler.
 */
interface CommandBus
{
	/**
	 * Runs the command's handler in one transaction and returns what the handler returns (nothing,
	 * or the id of what it created).
	 */
	public function dispatch(Command $command): mixed;
}
