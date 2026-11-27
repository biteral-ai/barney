<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Hosts, Application: one host, by key or by id.
 */
final readonly class FindHostQuery implements Query
{
	public function __construct(public string $keyOrId)
	{
	}
}
