<?php

declare(strict_types=1);

namespace App\Jobs\Domain\Job;

/**
 * Jobs, Domain: who the job is waiting for. Each row of the job list shows it as a dot.
 */
enum Turn: string
{
	/** The owner: to reply, approve, decide or answer. A dot in the job list. */
	case Owner = 'owner';
	/** Barney's roles are working on it. */
	case Barney = 'barney';
	/** Something outside both, such as a production migration only the owner runs elsewhere. */
	case Outside = 'outside';
	/** Nobody: the job is shipped or parked. */
	case Nobody = 'nobody';
}
