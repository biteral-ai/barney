<?php

declare(strict_types=1);

namespace App\Storage\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Storage, Application: removes a file from one of Barney's folders of the bucket, if it is there.
 */
final readonly class DeleteFileCommand implements Command
{
	public function __construct(
		public string $folder,
		public string $name,
	) {
	}
}
