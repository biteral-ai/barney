<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Hosts, Application: the host shows no picture any more.
 */
final readonly class RemoveHostImageCommand implements Command
{
	public function __construct(public string $hostKey)
	{
	}
}
