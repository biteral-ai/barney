<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Conversations, Application: the agent is still answering the item's last message.
 */
final class AgentBusy extends DomainException
{
	public static function create(): self
	{
		return new self('Lenny is still answering. Wait for the answer before writing again.');
	}
}
