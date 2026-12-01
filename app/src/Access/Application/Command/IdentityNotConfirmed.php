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
	/**
	 * @param bool $code whether the authenticator's code was asked (else the password)
	 */
	public static function wrong(bool $code): self
	{
		return new self($code ? 'That code is not right. Type the one your authenticator shows now.' : 'That password is not right.');
	}

	public static function tooOften(): self
	{
		return new self('Too many tries. Wait a few minutes and try again.');
	}
}
