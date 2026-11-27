<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Access, Application: who a setup link is for, when the link is still valid.
 */
final readonly class ShowInvitationQuery implements Query
{
	public function __construct(
		#[\SensitiveParameter]
		public string $token,
	) {
	}
}
