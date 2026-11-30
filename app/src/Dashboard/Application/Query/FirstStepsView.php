<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

/**
 * Dashboard, Application: the first steps, in order, or none once a job exists.
 */
final readonly class FirstStepsView
{
	/**
	 * @param list<FirstStep> $steps
	 */
	public function __construct(public array $steps)
	{
	}

	public function finished(): bool
	{
		return [] === $this->steps;
	}
}
