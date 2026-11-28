<?php

declare(strict_types=1);

namespace App\Jobs\Domain\Job;

/**
 * Jobs, Domain: where a job came from.
 */
enum Source: string
{
	/** Written by the owner, with what they want done. */
	case Backlog = 'backlog';
	/** Found by the triage role in Sentry. */
	case Sentry = 'sentry';
	/** A papercut a session logged. */
	case Papercut = 'papercut';
	/** A free conversation that turned into work. */
	case Conversation = 'conversation';
}
