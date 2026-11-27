<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\DomainEvent;
use App\Shared\Application\Bus\EventBus;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Shared kernel, Infrastructure: the event bus on Symfony Messenger.
 */
final readonly class MessengerEventBus implements EventBus
{
	public function __construct(private MessageBusInterface $eventBus)
	{
	}

	public function publish(DomainEvent $event): void
	{
		$this->eventBus->dispatch($event);
	}
}
