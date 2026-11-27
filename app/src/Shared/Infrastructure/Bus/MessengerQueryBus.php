<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\Query;
use App\Shared\Application\Bus\QueryBus;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Shared kernel, Infrastructure: the query bus on Symfony Messenger.
 *
 * Checks that the handler answered with the read model the caller expects, so a wrong wiring
 * fails loudly where it happens instead of later in a template.
 */
final class MessengerQueryBus implements QueryBus
{
	use HandleTrait;

	public function __construct(MessageBusInterface $queryBus)
	{
		$this->messageBus = $queryBus;
	}

	public function ask(Query $query, string $expected): object
	{
		try {
			$answer = $this->handle($query);
		} catch (HandlerFailedException $failure) {
			throw $failure->getPrevious() ?? $failure;
		}
		if (!$answer instanceof $expected) {
			throw new \LogicException($query::class.' answered with '.get_debug_type($answer).', not '.$expected);
		}

		return $answer;
	}
}
