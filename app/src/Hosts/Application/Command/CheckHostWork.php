<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Application\Bus\QuickWork;

/**
 * Hosts, Application: a host's check, done by the quick worker (CheckHostWorkHandler): one call to
 * its Docker, thirty seconds at most.
 */
final readonly class CheckHostWork implements QuickWork
{
	public function __construct(public string $host)
	{
	}
}
