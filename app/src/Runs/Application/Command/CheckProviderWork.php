<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Work;

/**
 * Runs, Application: the work of checking a provider, on the work worker. `waited` counts the times
 * it found the environment still rebuilding and came back later.
 */
final readonly class CheckProviderWork implements Work
{
	public function __construct(
		public string $turnId,
		public int $waited = 0,
	) {
	}
}
