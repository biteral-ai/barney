<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Dashboard, Application: how far this installation is from its first working project, as the
 * steps the left column shows until the first job exists. Answers with a FirstStepsView.
 */
final readonly class FirstStepsQuery implements Query
{
}
