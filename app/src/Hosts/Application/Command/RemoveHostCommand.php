<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Hosts, Application: forget a work host: its address, its pinned key and Barney's key pair for
 * it. Refused while a project's environment is on it. Nothing is done on the machine itself.
 */
final readonly class RemoveHostCommand implements Command
{
	public function __construct(public string $hostKey)
	{
	}
}
