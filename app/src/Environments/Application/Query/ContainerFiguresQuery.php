<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Environments, Application: what every project's containers use, as the sampler last saved it.
 * Never asks the hosts.
 */
final readonly class ContainerFiguresQuery implements Query
{
}
