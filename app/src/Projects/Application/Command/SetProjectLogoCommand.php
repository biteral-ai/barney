<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Projects, Application: a project's logo, from a picture the person uploaded (PNG, JPEG or WebP,
 * 5 MB at most). It is drawn again square, 512 pixels, as WebP, and kept in the bucket.
 */
final readonly class SetProjectLogoCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $picture,
	) {
	}
}
