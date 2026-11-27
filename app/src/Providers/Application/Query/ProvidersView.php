<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: every provider.
 */
final readonly class ProvidersView
{
	/**
	 * @param list<ProviderView> $providers
	 */
	public function __construct(public array $providers)
	{
	}
}
