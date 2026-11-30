<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Bus\LongWork;
use App\Shared\Application\Bus\QuickWork;
use App\Shared\Application\Bus\Work;
use App\Shared\Application\Bus\WorkQueue;

/**
 * A work queue that keeps what it is given, with its delay, and runs nothing.
 */
final class RecordedWork implements WorkQueue
{
	/** @var list<array{work: Work|QuickWork|LongWork, delay: int}> */
	public array $queued = [];

	public function queue(Work|QuickWork|LongWork $work, int $delaySeconds = 0): void
	{
		$this->queued[] = ['work' => $work, 'delay' => $delaySeconds];
	}
}
