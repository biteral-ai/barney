<?php

declare(strict_types=1);

namespace App\Items\Domain\Item;

/**
 * Items, Domain: where an item came from.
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
