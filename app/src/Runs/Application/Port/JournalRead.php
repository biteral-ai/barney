<?php

declare(strict_types=1);

namespace App\Runs\Application\Port;

/**
 * Runs, Application: what was read of a turn's journal: the new output from the cursor on, and
 * the program's exit code once it has ended.
 */
final readonly class JournalRead
{
	public function __construct(
		public string $output,
		public ?int $exitCode,
	) {
	}
}
