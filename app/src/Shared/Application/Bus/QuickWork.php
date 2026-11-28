<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application: a short piece of background work that must not wait behind long
 * work, such as naming a job while its first turn runs. It goes through its own transport and
 * worker (`quick`, config/packages/messenger.yaml). Dispatched with WorkQueue; handled by a
 * handler marked AsWorkHandler.
 */
interface QuickWork
{
}
