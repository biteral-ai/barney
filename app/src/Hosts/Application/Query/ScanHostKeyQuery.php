<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Hosts, Application: ask a host for its own SSH key, to show its fingerprint before trusting it.
 */
final readonly class ScanHostKeyQuery implements Query
{
	public function __construct(public string $host)
	{
	}
}
