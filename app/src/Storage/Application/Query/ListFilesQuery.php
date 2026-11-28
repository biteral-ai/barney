<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Storage, Application: the files of one of Barney's folders in the bucket. Answers with a
 * FilesView.
 */
final readonly class ListFilesQuery implements Query
{
	public function __construct(public string $folder)
	{
	}
}
