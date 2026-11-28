<?php

declare(strict_types=1);

namespace App\Storage\Domain;

use App\Shared\Domain\Exception\DomainException;

/**
 * Storage, Domain: something needs the bucket, and none is connected yet.
 */
final class StorageNotConnected extends DomainException
{
	public static function create(): self
	{
		return new self('No storage is connected. Connect an S3 bucket in Settings, Storage first.');
	}
}
