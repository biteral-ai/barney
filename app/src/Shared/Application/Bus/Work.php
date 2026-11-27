<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application: a piece of long work done by the worker, in the background
 * (config/packages/messenger.yaml). Dispatched with WorkQueue; handled by a handler marked
 * AsWorkHandler.
 */
interface Work
{
}
