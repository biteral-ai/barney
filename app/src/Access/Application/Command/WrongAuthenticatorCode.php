<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Access, Application: the code typed during setup is not the one the authenticator app shows,
 * so the app was not added correctly and the setup must not complete.
 */
final class WrongAuthenticatorCode extends DomainException
{
	public static function create(): self
	{
		return new self('That code does not match. Check the authenticator app and try again.');
	}
}
