<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

/**
 * Hosts, Application: the result of checking a host.
 */
final readonly class HostCheck
{
	public function __construct(
		public bool $ok,
		public string $report,
	) {
	}
}
