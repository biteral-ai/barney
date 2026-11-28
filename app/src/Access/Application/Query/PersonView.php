<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

/**
 * Access, Application read model: a person as the People screen lists them. `image` is the name
 * of their profile image in the bucket's `profile-images` folder, or null.
 */
final readonly class PersonView
{
	public function __construct(
		public string $email,
		public string $name,
		public bool $canSignIn,
		public int $recoveryCodesLeft,
		public \DateTimeImmutable $createdAt,
		public ?string $image = null,
	) {
	}
}
