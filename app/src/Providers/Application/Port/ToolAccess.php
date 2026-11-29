<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application: what the agent may do in one turn, said without any program's tool
 * names. Each adapter turns it into its own program's tools and permissions, so a level means the
 * same thing whichever program runs the turn.
 */
enum ToolAccess: string
{
	/** No tool at all: the agent only answers (naming a job). */
	case None = 'none';

	/** Reading and searching the clone, and using the skills Barney gives: the agent changes nothing. */
	case ReadOnly = 'read-only';
}
