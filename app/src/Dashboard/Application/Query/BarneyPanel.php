<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

/**
 * Dashboard, Application read model: what Barney itself is doing. `answering` and `queued` are the
 * agents' answer turns running and waiting; `building` the environments with a step under way;
 * `naming` the job titles being suggested; `bucket` whether a bucket is connected.
 */
final readonly class BarneyPanel
{
	public function __construct(
		public int $answering,
		public int $queued,
		public int $building,
		public int $naming,
		public bool $bucket,
	) {
	}
}
