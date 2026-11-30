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

	/**
	 * A new provider answered one short question in a project's environment, to show it worked. No
	 * job. No new ones since 2026-11-30 (Barney checks a credential itself); kept for the ledger.
	 */
	case Check = 'check';
}
