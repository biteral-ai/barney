<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: say how the provider took a turn: its credential refused (an expired or
 * revoked token, a deleted key), the turn refused for another reason (`rejection`: no credit left,
 * no access), or let in and gone through; `reason` and `rejection` in the provider's own words.
 */
final readonly class ReportCredentialCommand implements Command
{
	public function __construct(
		public string $key,
		public bool $refused,
		public ?string $reason = null,
		public ?string $rejection = null,
	) {
	}
}
