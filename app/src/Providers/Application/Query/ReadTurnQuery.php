<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Providers, Application: read what a provider's program printed for one turn. Answers the
 * TurnOutcome. `light` says the turn ran on the program's lightest model (TurnRequest::$light);
 * otherwise `model` is the one it was started with (TurnRequest::$model), null for the default.
 */
final readonly class ReadTurnQuery implements Query
{
	public function __construct(
		public string $key,
		public string $output,
		public bool $light = false,
		public ?string $model = null,
	) {
	}
}
