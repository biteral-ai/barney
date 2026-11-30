<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Storage, Application: how much of the bucket each of Barney's folders takes, and in all.
 * Answers StorageUsageView. Asks the bucket, so only the Storage page asks it.
 */
final readonly class StorageUsageQuery implements Query
{
}
