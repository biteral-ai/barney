<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Access, Application: a person's profile image, from a picture they uploaded (PNG, JPEG or WebP,
 * 5 MB at most). It is drawn again square, 256 pixels, as WebP, and kept in the bucket.
 */
final readonly class SetProfileImageCommand implements Command
{
	public function __construct(
		public string $email,
		public string $picture,
	) {
	}
}
