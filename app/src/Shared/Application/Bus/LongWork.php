<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application: background work that may take long, in one piece (building a
 * project's image, its setup: up to an hour). It goes through its own transport and worker
 * (`steps`, config/packages/messenger.yaml), so the agents' turns, followed a step at a time on
 * the `work` transport, never wait behind it. Dispatched with WorkQueue; handled by a handler
 * marked AsWorkHandler.
 */
interface LongWork
{
}
