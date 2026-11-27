<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Providers, Application: one provider, by key.
 */
final readonly class FindProviderQuery implements Query
{
	public function __construct(public string $key)
	{
	}
}
