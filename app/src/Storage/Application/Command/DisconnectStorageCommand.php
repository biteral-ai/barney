<?php

declare(strict_types=1);

namespace App\Storage\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Storage, Application: forgets the bucket connection. The files in the bucket stay there; logos
 * and profile images stop showing until a bucket is connected again.
 */
final readonly class DisconnectStorageCommand implements Command
{
}
