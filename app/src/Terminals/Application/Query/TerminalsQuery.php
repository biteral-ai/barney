<?php

declare(strict_types=1);

namespace App\Terminals\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Terminals, Application: every output Barney has from the work hosts, for the terminal logs panel.
 * Answers with a TerminalsView. Reads only the database, so it can be asked every few seconds.
 */
final readonly class TerminalsQuery implements Query
{
}
