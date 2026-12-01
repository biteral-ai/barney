<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Environments, Application: what each environment's last step printed, and whether it still runs,
 * without asking the hosts. Answers with EnvironmentOutputs. For the terminal logs panel
 * (Terminals), asked every few seconds: it reads only the database.
 */
final readonly class ListEnvironmentOutputsQuery implements Query
{
}
