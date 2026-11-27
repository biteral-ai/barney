<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: add a provider or change its pinned version and model. The release's
 * checksum is fetched from the publisher once, here, and kept.
 */
final readonly class ConfigureProviderCommand implements Command
{
	public function __construct(
		public string $key,
		public string $kind,
		public string $version,
		public ?string $model = null,
	) {
	}
}
