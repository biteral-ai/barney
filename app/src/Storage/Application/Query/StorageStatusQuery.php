<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Storage, Application: whether a bucket is connected, and which. Answers with a StorageStatusView.
 */
final readonly class StorageStatusQuery implements Query
{
}
