<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

/**
 * Storage, Application read model: each of Barney's folders (by its name, in Folder's order) with
 * its files and their bytes, and the totals; or, when the bucket could not be asked, why.
 */
final readonly class StorageUsageView
{
	/**
	 * @param array<string, array{files: int, bytes: int}> $folders
	 */
	public function __construct(
		public array $folders,
		public int $files,
		public int $bytes,
		public ?string $problem = null,
	) {
	}
}
