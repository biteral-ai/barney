<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application: the tokens one model used in a turn.
 */
final readonly class ModelTokens
{
	public function __construct(
		public string $model,
		public int $input,
		public int $output,
		public int $cacheRead,
		public int $cacheWrite,
	) {
	}

	public function total(): int
	{
		return $this->input + $this->output + $this->cacheRead + $this->cacheWrite;
	}
}
