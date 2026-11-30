<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Command\ProviderNotReady;
use App\Providers\Application\ModelChoice;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Providers, Application: handles ReadTurnQuery.
 */
#[AsQueryHandler]
final readonly class ReadTurnHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
		private ModelChoice $choice,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(ReadTurnQuery $query): TurnOutcome
	{
		$provider = $this->providers->findByKey($query->key) ?? throw ProviderNotReady::unknown($query->key);

		$program = $this->programs->for($provider->kind());

		return $program->readTurn($query->output, $query->light ? $program->lightModel() : $this->choice->model($provider, $query->model));
	}
}
