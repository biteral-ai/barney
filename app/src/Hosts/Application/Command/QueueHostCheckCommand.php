<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Hosts, Application: check a host again in the background (CheckHostWork), so no page waits on
 * the host; the host shows the check under way until it ends. Returns at once.
 */
final readonly class QueueHostCheckCommand implements Command
{
	public function __construct(public string $host)
	{
	}
}
