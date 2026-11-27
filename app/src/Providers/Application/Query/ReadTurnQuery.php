<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Providers, Application: read what a provider's program printed for one turn. Answers the
 * TurnOutcome.
 */
final readonly class ReadTurnQuery implements Query
{
	public function __construct(
		public string $key,
		public string $output,
	) {
	}
}
