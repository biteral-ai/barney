<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\Command;
use App\Shared\Application\Bus\CommandBus;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Shared kernel, Infrastructure: the command bus on Symfony Messenger.
 *
 * Unwraps Messenger's HandlerFailedException so that callers see the handler's own exception (a
 * domain rule broken), not the framework's wrapper.
 */
final class MessengerCommandBus implements CommandBus
{
	use HandleTrait;

	public function __construct(MessageBusInterface $commandBus)
	{
		$this->messageBus = $commandBus;
	}

	public function dispatch(Command $command): mixed
	{
		try {
			return $this->handle($command);
		} catch (HandlerFailedException $failure) {
			throw $failure->getPrevious() ?? $failure;
		}
	}
}
