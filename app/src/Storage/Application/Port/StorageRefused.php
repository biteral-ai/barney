<?php

declare(strict_types=1);

namespace App\Storage\Application\Port;

use App\Shared\Domain\Exception\DomainException;

/**
 * Storage, Application: the bucket's service could not be reached, or refused what was asked.
 */
final class StorageRefused extends DomainException
{
	public static function because(string $why): self
	{
		return new self($why);
	}
}
