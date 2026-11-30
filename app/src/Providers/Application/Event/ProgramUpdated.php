<?php

declare(strict_types=1);

namespace App\Providers\Application\Event;

use App\Shared\Application\Bus\DomainEvent;

/**
 * Providers, Application: a provider's program was pinned to another version
 * (ConfigureProviderHandler). The environments that use the provider install it when their
 * container is built again.
 */
final readonly class ProgramUpdated implements DomainEvent
{
	public function __construct(
		public string $provider,
		public string $version,
	) {
	}
}
