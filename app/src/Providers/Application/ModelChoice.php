<?php

declare(strict_types=1);

namespace App\Providers\Application;

use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Application\Query\ModelsView;
use App\Providers\Domain\Provider\Provider;

/**
 * Providers, Application: which models a turn may run on, one policy for the box's model switch
 * (ModelsQuery) and for preparing the turn (PrepareTurnQuery), so the box never offers what a turn
 * would refuse. The models the last check of the credential listed, the current ones first and the
 * rest behind "More"; before any listing (never checked, or a check that failed), the program's own
 * list, all current. The default is the program's when listed, else the first current model. A
 * model's effort levels, when the listing gave them, are the ones of the program it accepts.
 */
final readonly class ModelChoice
{
	public function __construct(private AgentPrograms $programs)
	{
	}

	public function of(Provider $provider): ModelsView
	{
		$program = $this->programs->for($provider->kind());
		$listed = $provider->models();
		if (null === $listed || [] === $listed) {
			return new ModelsView($program->models(), $program->defaultModel());
		}
		$current = [];
		$more = [];
		$efforts = [];
		foreach ($listed as $model) {
			if ($model->current) {
				$current[$model->id] = $model->name;
			} else {
				$more[$model->id] = $model->name;
			}
			if (null !== $model->effortLevels) {
				$efforts[$model->id] = array_values(array_intersect($program->effortLevels(), $model->effortLevels));
			}
		}
		$default = $program->defaultModel();
		if (!isset($current[$default]) && !isset($more[$default])) {
			$default = array_key_first($current) ?? array_key_first($more);
		}

		return new ModelsView($current, $default, $more, $efforts);
	}

	/**
	 * The model asked for when a turn may run on it, the default otherwise: a name that is not
	 * offered never reaches the program's command line.
	 */
	public function model(Provider $provider, ?string $asked): string
	{
		$choice = $this->of($provider);
		if (null !== $asked && $choice->offers($asked)) {
			return $asked;
		}

		return $choice->default ?? $this->programs->for($provider->kind())->defaultModel();
	}

	/**
	 * The effort asked for when the model accepts it, null (the program's own default) otherwise:
	 * a level the model refuses is never passed on.
	 */
	public function effort(Provider $provider, string $model, ?string $asked): ?string
	{
		$levels = $this->of($provider)->efforts[$model] ?? null;

		return null === $levels || null === $asked || \in_array($asked, $levels, true) ? $asked : null;
	}
}
