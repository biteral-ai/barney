<?php

declare(strict_types=1);

namespace App\Items\Domain\Item;

/**
 * Items, Domain: who the item is waiting for. The Inbox is grouped by it.
 */
enum Turn: string
{
	/** The owner: to reply, approve, decide or answer. "Needs you" in the Inbox. */
	case Owner = 'owner';
	/** Lenny's roles are working on it. */
	case Lenny = 'lenny';
	/** Something outside both, such as a production migration only the owner runs elsewhere. */
	case Outside = 'outside';
	/** Nobody: the item is shipped or parked. */
	case Nobody = 'nobody';
}
