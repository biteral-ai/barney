<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\DomainEvent;
use App\Shared\Application\Bus\EventBus;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Shared kernel, Infrastructure: the event bus on Symfony Messenger.
 *
 * Unwraps Messenger's HandlerFailedException, as the command bus does, so that a subscriber
 * refusing (a domain rule: a project cannot be removed while a turn of it runs) reaches the
 * publisher, and through it the command's caller, as its own exception.
 */
final readonly class MessengerEventBus implements EventBus
{
	public function __construct(private MessageBusInterface $eventBus)
	{
	}

	public function publish(DomainEvent $event): void
	{
		try {
			$this->eventBus->dispatch($event);
		} catch (HandlerFailedException $failure) {
			throw $failure->getPrevious() ?? $failure;
		}
	}
}
