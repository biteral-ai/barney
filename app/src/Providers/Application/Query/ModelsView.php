<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application read model: the models a turn may run on (ModelChoice), by the program's
 * name for each with the name people know it by: the current ones, listed first, and the rest of
 * the account's models, behind "More", each in the order they are listed (both empty for an unknown
 * provider); the one a turn runs on when none is chosen; and the effort levels of the models whose
 * levels are known (a model not there takes all of the program's).
 */
final readonly class ModelsView
{
	/**
	 * @param array<string, string>       $models
	 * @param array<string, string>       $more
	 * @param array<string, list<string>> $efforts
	 */
	public function __construct(
		public array $models,
		public ?string $default,
		public array $more = [],
		public array $efforts = [],
	) {
	}

	/**
	 * Whether a turn may run on this model.
	 */
	public function offers(string $model): bool
	{
		return \array_key_exists($model, $this->models) || \array_key_exists($model, $this->more);
	}

	/**
	 * The model's name, whichever list it is in, or null.
	 */
	public function nameOf(string $model): ?string
	{
		return $this->models[$model] ?? $this->more[$model] ?? null;
	}
}
