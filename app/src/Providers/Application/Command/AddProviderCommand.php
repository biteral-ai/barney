<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: add a provider from the Settings wizard: a program, the name the owner
 * gives it, and its credential, together. Answers the provider's key.
 */
final readonly class AddProviderCommand implements Command
{
	public function __construct(
		public string $kind,
		public string $name,
		public string $credentialKind,
		#[\SensitiveParameter]
		public string $credential,
	) {
	}
}
