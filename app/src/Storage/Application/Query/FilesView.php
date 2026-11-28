<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

/**
 * Storage, Application read model: files of a folder; each `name` is its path inside the folder.
 */
final readonly class FilesView
{
	/**
	 * @param list<array{name: string, size: int, modifiedAt: \DateTimeImmutable}> $files
	 */
	public function __construct(public array $files)
	{
	}
}
