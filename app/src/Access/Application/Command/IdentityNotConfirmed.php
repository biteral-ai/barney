<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Access, Application: the password or the code did not confirm who the person is, or they have
 * tried too often. Which of the two was wrong is never said.
 */
final class IdentityNotConfirmed extends DomainException
{
	public static function wrong(): self
	{
		return new self('The password or the code is not right.');
	}

	public static function tooOften(): self
	{
		return new self('Too many tries. Wait a few minutes and try again.');
	}
}
