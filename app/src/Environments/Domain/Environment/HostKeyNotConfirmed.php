<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

use App\Shared\Domain\Exception\DomainException;

/**
 * Environments, Domain: the repository's server publishes no key, and the one read from it has not
 * been confirmed by the owner (or is not the one shown to them).
 */
final class HostKeyNotConfirmed extends DomainException
{
	public static function notRead(): self
	{
		return new self('The server\'s key has not been read yet.');
	}

	public static function changed(): self
	{
		return new self('The server\'s key is not the one shown. Look at it again before confirming.');
	}
}
