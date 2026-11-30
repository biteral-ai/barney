<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: remove a provider and its credential for good. Refused while a project
 * uses it.
 */
final readonly class RemoveProviderCommand implements Command
{
	public function __construct(public string $key)
	{
	}
}
