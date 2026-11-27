<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application: marker of every event one context publishes for others.
 *
 * Events carry the effects of a change across contexts, so that no context reaches into
 * another to make something happen.
 */
interface DomainEvent
{
}
