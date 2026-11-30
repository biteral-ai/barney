<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: say whether a turn's program was let in with the provider's credential
 * or refused (an expired or revoked token, a deleted key).
 */
final readonly class ReportCredentialCommand implements Command
{
	public function __construct(
		public string $key,
		public bool $refused,
	) {
	}
}
