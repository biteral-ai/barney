<?php

declare(strict_types=1);

namespace App\Backups\Application\Port;

use App\Shared\Domain\Exception\DomainException;

/**
 * Backups, Application: a backup's database does not open: it was changed, cut short or taken from
 * another backup. Nothing is restored from it.
 */
final class BackupDamaged extends DomainException
{
	public static function create(): self
	{
		return new self('This backup was changed or damaged since it was made. Nothing was restored.');
	}
}
