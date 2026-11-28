<?php

declare(strict_types=1);

namespace App\Jobs\Domain\Job;

use App\Shared\Domain\Exception\DomainException;

/**
 * Jobs, Domain: a move the job's life does not allow, such as building what was never
 * approved, or handing a shipped job to someone.
 */
final class IllegalMove extends DomainException
{
	public static function phase(Phase $from, Phase $to): self
	{
		return new self('A job cannot move from '.$from->value.' to '.$to->value.'.');
	}

	public static function turn(Phase $phase, Turn $turn): self
	{
		return new self('A job in '.$phase->value.' cannot wait for '.$turn->value.'.');
	}
}
