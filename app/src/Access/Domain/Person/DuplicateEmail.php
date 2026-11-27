<?php

declare(strict_types=1);

namespace App\Access\Domain\Person;

use App\Shared\Domain\Exception\DomainException;

/**
 * Access, Domain: two people cannot sign in with the same email address.
 */
final class DuplicateEmail extends DomainException
{
	public static function of(EmailAddress $email): self
	{
		return new self('Someone already signs in with "'.$email->value.'".');
	}
}
