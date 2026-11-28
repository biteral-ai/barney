<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Storage, Application: one file of Barney's folders in the bucket. Answers with a FileView.
 */
final readonly class FileQuery implements Query
{
	public function __construct(
		public string $folder,
		public string $name,
	) {
	}
}
