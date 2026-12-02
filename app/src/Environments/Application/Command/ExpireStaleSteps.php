<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: end as failed the steps whose worker went away (it has not said it
 * is alive for Environment::STALE_SECONDS), and end on the host what they left running, so no
 * environment stays busy for ever and no setup goes on unwatched. Sent every minute by the
 * Environments schedule.
 */
final readonly class ExpireStaleSteps implements Command
{
}
