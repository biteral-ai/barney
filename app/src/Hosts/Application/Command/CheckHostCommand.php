<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Hosts, Application: connect to a host and check it can run environments: Docker answers, and
 * the Sysbox runtime is there. Answers the HostCheck; the result is also kept on the host.
 */
final readonly class CheckHostCommand implements Command
{
	public function __construct(public string $host)
	{
	}
}
