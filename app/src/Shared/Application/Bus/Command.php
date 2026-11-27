<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application: marker of every command message.
 *
 * Commands change state and return nothing (or the id of what they created); queries read and
 * return a read model. The two are separate models on separate buses (CQRS).
 */
interface Command
{
}
