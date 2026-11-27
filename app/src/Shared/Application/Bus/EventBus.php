<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application port: publishes an event to every context subscribed to it (none
 * is fine).
 */
interface EventBus
{
	public function publish(DomainEvent $event): void;
}
