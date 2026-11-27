<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: give a provider its credential (a subscription token or an API key).
 */
final readonly class SetProviderCredentialCommand implements Command
{
	public function __construct(
		public string $key,
		public string $kind,
		#[\SensitiveParameter]
		public string $credential,
	) {
	}
}
