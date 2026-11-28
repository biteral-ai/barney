<?php

declare(strict_types=1);

namespace App\Shared\Domain\Time;

/**
 * Shared kernel, Domain port: the current time.
 *
 * Domain and Application code never call `new \DateTimeImmutable()` themselves, so that tests
 * can fix the time and every moment is in UTC (the only zone Barney stores).
 */
interface Clock
{
	/**
	 * Now, in UTC.
	 */
	public function now(): \DateTimeImmutable;
}
