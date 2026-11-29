<?php

declare(strict_types=1);

namespace App\Runs\Domain\Turn;

/**
 * Runs, Domain: what a turn is for.
 */
enum TurnPurpose: string
{
	/** The agent answers the person's message, in the job's conversation. */
	case Answer = 'answer';
	/** The program's lightest model names the job from its first message. No tools, no session. */
	case Title = 'title';

	/** A new provider answers one short question in a project's environment, to show it works. No job. */
	case Check = 'check';
}
