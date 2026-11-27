<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: what the agent did, one line per action.
 */
final readonly class ProgressView
{
	/**
	 * @param list<string> $lines
	 */
	public function __construct(public array $lines)
	{
	}
}
