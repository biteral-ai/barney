<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: how to install a provider's program in an image.
 */
final readonly class ProviderImageView
{
	public function __construct(
		public string $instructions,
		public string $version,
	) {
	}
}
