<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\QuickWork;

/**
 * Runs, Application: the work of naming a job, on the quick worker.
 */
final readonly class NameJobWork implements QuickWork
{
	public function __construct(public string $turnId)
	{
	}
}
