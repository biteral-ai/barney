<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Providers, Application: one short line per thing the agent did in part of a turn's output.
 * Answers a ProgressView.
 */
final readonly class DescribeProgressQuery implements Query
{
	public function __construct(
		public string $key,
		public string $lines,
	) {
	}
}
