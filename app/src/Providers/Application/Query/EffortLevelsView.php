<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: a program's effort levels, lowest first (empty when it has
 * none), and the one Barney recommends.
 */
final readonly class EffortLevelsView
{
	/**
	 * @param list<string> $levels
	 */
	public function __construct(
		public array $levels,
		public ?string $recommended,
	) {
	}
}
