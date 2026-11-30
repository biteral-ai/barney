<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

/**
 * Runs, Application: what one step of a turn (TurnStepper) leaves to do: come back after `delay`
 * seconds, with `failures` reads in a row that did not reach the container, or nothing: the turn
 * has ended, finished or failed, and is saved.
 */
final readonly class TurnStep
{
	private function __construct(
		public bool $ended,
		public int $delay,
		public int $failures,
	) {
	}

	public static function again(int $delay, int $failures = 0): self
	{
		return new self(false, $delay, $failures);
	}

	public static function ended(): self
	{
		return new self(true, 0, 0);
	}
}
