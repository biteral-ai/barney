<?php

declare(strict_types=1);

namespace App\Runs\Application\Port;

/**
 * Runs, Application: the files one turn needs in its container, by path relative to the turn's
 * own folder.
 */
final readonly class TurnFiles
{
	/**
	 * @param array<string, string> $files
	 */
	public function __construct(public array $files)
	{
	}
}
