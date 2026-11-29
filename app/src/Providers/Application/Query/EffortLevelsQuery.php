<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Providers, Application: the effort levels a provider's program accepts. Answers EffortLevelsView.
 */
final readonly class EffortLevelsQuery implements Query
{
	public function __construct(public string $provider)
	{
	}
}
