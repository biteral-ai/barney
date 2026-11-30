<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: add what one turn cost, in US dollars as its program reckoned it, to its
 * provider's spending this month and today.
 */
final readonly class RecordSpendingCommand implements Command
{
	public function __construct(
		public string $key,
		public float $dollars,
	) {
	}
}
