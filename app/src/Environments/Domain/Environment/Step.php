<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: the steps of an environment's life, in the order they come: its container
 * built (again), its repository cloned or fetched, the project's setup run, then its services
 * started and stopped at will.
 */
enum Step: string
{
	case Create = 'create';
	case Clone = 'clone';
	case Setup = 'setup';
	case Start = 'start';
	case Stop = 'stop';

	/**
	 * How far along the environment's life the step is; starting and stopping are as far.
	 */
	public function rank(): int
	{
		return match ($this) {
			self::Create => 1,
			self::Clone => 2,
			self::Setup => 3,
			self::Start, self::Stop => 4,
		};
	}
}
