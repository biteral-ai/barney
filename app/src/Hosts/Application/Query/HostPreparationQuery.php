<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Hosts, Application: whether the preparation script has finished on a host not trusted yet.
 * Answers with a HostPreparation. Asks the machine (SSH), so a few seconds at most.
 */
final readonly class HostPreparationQuery implements Query
{
	public function __construct(public string $host)
	{
	}
}
