<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Dashboard, Application: the whole installation at this moment, as the dashboard draws it.
 * Answers with a DashboardView. Asks no host: the containers' figures are the sampler's.
 */
final readonly class DashboardQuery implements Query
{
}
