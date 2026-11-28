<?php

declare(strict_types=1);

namespace App\Storage\Application\Port;

/**
 * Storage, Application: one object in the bucket: its key under the prefix, size and when it was
 * last written.
 */
final readonly class StoredObject
{
	public function __construct(
		public string $key,
		public int $size,
		public \DateTimeImmutable $modifiedAt,
	) {
	}
}
