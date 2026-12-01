<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: the output of every environment that has run a step.
 */
final readonly class EnvironmentOutputs
{
	/**
	 * @param list<EnvironmentOutput> $outputs
	 */
	public function __construct(public array $outputs)
	{
	}
}
