<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Time;

use App\Shared\Domain\Time\Clock;
use Psr\Clock\ClockInterface;

/**
 * Shared kernel, Infrastructure: Barney's clock, in the shape libraries expect (PSR-20). Libraries
 * that need the time are given this, so that there is one clock and a test that moves it moves
 * it everywhere.
 */
final readonly class PsrClock implements ClockInterface
{
	public function __construct(private Clock $clock)
	{
	}

	public function now(): \DateTimeImmutable
	{
		return $this->clock->now();
	}
}
