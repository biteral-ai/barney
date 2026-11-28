<?php

declare(strict_types=1);

namespace App\Backups\Application\Port;

use App\Shared\Domain\Exception\DomainException;

/**
 * Backups, Application: the passphrase does not open the backup's key.
 */
final class WrongPassphrase extends DomainException
{
	public static function create(): self
	{
		return new self('That passphrase does not open this backup.');
	}
}
