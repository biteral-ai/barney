<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: one model a provider's account offers, as its last check
 * listed it: the program's name for it, the name people know it by, whether it is the newest of its
 * family, its context window in tokens and whether it reads images (null when the listing does not
 * say).
 */
final readonly class ModelView
{
	public function __construct(
		public string $id,
		public string $name,
		public bool $current,
		public ?int $contextWindow,
		public ?bool $images,
	) {
	}
}
