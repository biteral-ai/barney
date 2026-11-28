<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application port: hands long work to the worker. Returns at once.
 */
interface WorkQueue
{
	public function queue(Work|QuickWork $work): void;
}
