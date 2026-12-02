<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\QuickWork;

/**
 * Environments, Application: end what a step whose worker went away left running in the
 * project's container (a setup, a clone), so it does not go on unwatched. Queued by the sweep of
 * stale steps.
 */
final readonly class EndLeftoverWork implements QuickWork
{
	public function __construct(public string $project)
	{
	}
}
