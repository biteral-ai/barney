<?php

declare(strict_types=1);

namespace App\Access\Domain\Person;

use App\Shared\Domain\Exception\DomainException;

/**
 * Access, Domain: a setup link that was never issued, was already used, or has expired. The three
 * cases answer the same on purpose, so that a stranger learns nothing from trying links.
 */
final class InvitationNotValid extends DomainException
{
	public static function create(): self
	{
		return new self('This setup link is not valid any more. Ask for a new one.');
	}
}
