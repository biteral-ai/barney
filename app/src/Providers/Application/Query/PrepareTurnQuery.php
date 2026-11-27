<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Port\TurnRequest;
use App\Shared\Application\Bus\Query;

/**
 * Providers, Application: the command line and the credential for one turn with a provider.
 * Answers a PreparedTurn. Only the code that starts a turn asks this.
 */
final readonly class PrepareTurnQuery implements Query
{
	public function __construct(
		public string $key,
		public TurnRequest $request,
	) {
	}
}
