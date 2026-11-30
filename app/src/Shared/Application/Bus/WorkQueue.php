<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application port: hands long work to the worker. Returns at once.
 */
interface WorkQueue
{
	/**
	 * @param int $delaySeconds how long the worker waits before doing it (work that waits for
	 *                          something else to finish first)
	 */
	public function queue(Work|QuickWork|LongWork $work, int $delaySeconds = 0): void;
}
