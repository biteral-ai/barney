<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\ModelChoice;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderModel;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: a provider as its read model shows it (ProviderView), never with its
 * credential, with what its program takes and reports.
 */
final readonly class ProviderViews
{
	public function __construct(
		private AgentPrograms $programs,
		private Clock $clock,
		private ModelChoice $choice,
	) {
	}

	public function of(Provider $provider): ProviderView
	{
		$program = $this->programs->for($provider->kind());
		$choice = $this->choice->of($provider);

		return new ProviderView(
			$provider->key(),
			$provider->name(),
			$provider->kind()->value,
			$provider->version(),
			$provider->releaseChecksum(),
			$choice->nameOf((string) $choice->default) ?? $program->defaultModel(),
			$provider->credentialKind()?->value,
			array_map(static fn (CredentialKind $kind): string => $kind->value, $program->credentialKinds()),
			null !== $provider->credentialKind() && $program->reportsLimits($provider->credentialKind()),
			$provider->weeklyUtilization(),
			$provider->weeklyResetsAt(),
			$provider->sessionUtilization(),
			$provider->sessionResetsAt(),
			$provider->limitsReportedAt(),
			$provider->spentThisMonth($this->clock->now()),
			$provider->spentToday($this->clock->now()),
			$provider->spendingSince(),
			$provider->credentialRefusedAt(),
			array_map(static fn (ProviderModel $model): ModelView => new ModelView($model->id, $model->name, $model->current, $model->contextWindow, $model->images, $model->maxOutput, $model->effortLevels), $provider->models() ?? []),
			$provider->modelsListedAt(),
			$provider->checkingSince(),
			$provider->checkProblem(),
			version_compare($program->testedVersion(), $provider->version(), '>') ? $program->testedVersion() : null,
			$provider->credentialHint(),
			$provider->credentialProblem(),
			$provider->rejection(),
			$provider->rejectedAt(),
		);
	}
}
