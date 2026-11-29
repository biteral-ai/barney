<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: add a provider by its key (the console) or change its pinned version and
 * model. The release's checksum is fetched from the publisher once, here, and kept. A provider
 * added so is named after its key; the Settings wizard adds with AddProviderCommand.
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
