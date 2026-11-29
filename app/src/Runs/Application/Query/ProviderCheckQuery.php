<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Runs, Application: how the last check of a provider went. Answers a ProviderCheckView.
 */
final readonly class ProviderCheckQuery implements Query
{
	public function __construct(public string $provider)
	{
	}
}
