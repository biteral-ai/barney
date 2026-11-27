<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

/**
 * Access, Application read model: the person a valid setup link belongs to.
 */
final readonly class InvitationView
{
	public function __construct(
		public string $name,
		public string $email,
	) {
	}
}
