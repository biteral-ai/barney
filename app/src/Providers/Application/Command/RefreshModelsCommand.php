<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: check every provider's credential again, so a model the provider adds
 * shows up and a key revoked elsewhere is found. Sent once a day by ProvidersSchedule.
 */
final readonly class RefreshModelsCommand implements Command
{
}
