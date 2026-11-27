<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

use App\Providers\Domain\Provider\ProviderKind;

/**
 * Providers, Application port: the program for each kind of provider.
 */
interface AgentPrograms
{
	public function for(ProviderKind $kind): AgentProgram;
}
