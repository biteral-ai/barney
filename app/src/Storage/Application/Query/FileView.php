<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

/**
 * Storage, Application read model: a file's content and type.
 */
final readonly class FileView
{
	public function __construct(
		public string $body,
		public string $contentType,
	) {
	}
}
