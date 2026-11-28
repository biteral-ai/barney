<?php

declare(strict_types=1);

namespace App\Conversations\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Conversations, Application: the agent is still answering the job's last message.
 */
final class AgentBusy extends DomainException
{
	public static function create(): self
	{
		return new self('Barney is still answering. Wait for the answer before writing again.');
	}
}
