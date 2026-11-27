<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Access, Application: the chosen password is too short. Length is the one rule: it is what
 * makes a password hard to guess, and composition rules only make it hard to remember.
 */
final class PasswordTooWeak extends DomainException
{
	public static function create(int $minimum): self
	{
		return new self('Choose a password of at least '.$minimum.' characters.');
	}
}
