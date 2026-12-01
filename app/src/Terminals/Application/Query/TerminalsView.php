<?php

declare(strict_types=1);

namespace App\Terminals\Application\Query;

/**
 * Terminals, Application read model: every terminal, in the order of the projects they belong to.
 */
final readonly class TerminalsView
{
	/**
	 * @param list<Terminal> $terminals
	 */
	public function __construct(public array $terminals)
	{
	}
}
