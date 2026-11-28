<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

/**
 * Runs, Application read model: a job's turns, oldest first, and what they cost together.
 */
final readonly class JobTurnsView
{
	/**
	 * @param list<TurnView> $turns
	 */
	public function __construct(
		public array $turns,
		public int $totalTokens,
	) {
	}

	/**
	 * Whether any of its turns, the naming included, is still queued or running.
	 */
	public function anyOpen(): bool
	{
		foreach ($this->turns as $turn) {
			if ($turn->isOpen()) {
				return true;
			}
		}

		return false;
	}

	public function open(): ?TurnView
	{
		foreach ($this->turns as $turn) {
			if ($turn->isAnswer() && $turn->isOpen()) {
				return $turn;
			}
		}

		return null;
	}
}
