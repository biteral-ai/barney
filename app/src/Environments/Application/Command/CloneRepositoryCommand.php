<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: clone the project's repository into its environment, or fetch it.
 */
final readonly class CloneRepositoryCommand implements Command
{
	public function __construct(public string $project)
	{
	}
}
