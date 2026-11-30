<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

/**
 * Dashboard, Application read model: a work host. Its memory and processors are null until the
 * sampler has asked it; `image` is its picture's name in the bucket's `host-images`, or null.
 */
final readonly class HostPanel
{
	public function __construct(
		public string $id,
		public string $key,
		public string $name,
		public ?int $memoryBytes,
		public ?int $processors,
		public ?string $image = null,
	) {
	}
}
