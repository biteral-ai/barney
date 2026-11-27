<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

/**
 * Access, Application read model: a person as the People screen lists them.
 */
final readonly class PersonView
{
	public function __construct(
		public string $email,
		public string $name,
		public bool $canSignIn,
		public int $recoveryCodesLeft,
		public \DateTimeImmutable $createdAt,
	) {
	}
}
