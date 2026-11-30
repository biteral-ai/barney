<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Environments, Application: an agent's turn runs in the project's container; rebuilding it or
 * running its setup now would pull the container from under the agent.
 */
final class TurnRunning extends DomainException
{
	public static function in(string $project): self
	{
		return new self('An agent is working in '.$project.'\'s environment. Try again once its turn ends.');
	}
}
