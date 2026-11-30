<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: the models a program offers, by the program's name for each
 * with the name people know it by, in the order they are listed (empty for an unknown provider),
 * and the one a turn runs on when none is chosen.
 */
final readonly class ModelsView
{
	/**
	 * @param array<string, string> $models
	 */
	public function __construct(
		public array $models,
		public ?string $default,
	) {
	}
}
