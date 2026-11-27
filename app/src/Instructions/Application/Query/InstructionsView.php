<?php

declare(strict_types=1);

namespace App\Instructions\Application\Query;

/**
 * Instructions, Application read model: the files of one scope.
 */
final readonly class InstructionsView
{
	/**
	 * @param list<InstructionView> $files
	 */
	public function __construct(public array $files)
	{
	}
}
