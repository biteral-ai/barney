<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Hosts, Application: a host's picture, from one the person uploaded (PNG, JPEG or WebP, 5 MB at
 * most). It is drawn again square, 512 pixels, as WebP, and kept in the bucket.
 */
final readonly class SetHostImageCommand implements Command
{
	public function __construct(
		public string $hostKey,
		public string $picture,
	) {
	}
}
