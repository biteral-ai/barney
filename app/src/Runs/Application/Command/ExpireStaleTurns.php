<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Runs, Application: fail the turns still open well past the time they could take (their work was
 * lost: a worker killed, a database restored under them), so no job waits on them for ever. Sent
 * every five minutes by the Runs schedule.
 */
final readonly class ExpireStaleTurns implements Command
{
}
