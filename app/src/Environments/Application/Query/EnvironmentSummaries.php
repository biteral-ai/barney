<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: every environment's summary, by project key.
 */
final readonly class EnvironmentSummaries
{
	/**
	 * @param array<string, EnvironmentSummary> $byProject
	 */
	public function __construct(public array $byProject)
	{
	}
}
