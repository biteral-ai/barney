<?php

declare(strict_types=1);

namespace App\Storage\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Storage, Application: writes a file into one of Barney's folders of the bucket. `folder` is a
 * Folder value (`project-logos`, `profile-images`, `backups`); `name` a path inside it, made by
 * Barney, never by a person.
 */
final readonly class PutFileCommand implements Command
{
	public function __construct(
		public string $folder,
		public string $name,
		public string $body,
		public string $contentType,
	) {
	}
}
