<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Time;

use App\Shared\Domain\Time\Clock;

/**
 * Shared kernel, Infrastructure: the real clock, in UTC.
 */
final class SystemClock implements Clock
{
	public function now(): \DateTimeImmutable
	{
		return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
	}
}
