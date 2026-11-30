<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Command\ProviderNotReady;
use App\Providers\Application\ModelChoice;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Port\Secrets;

/**
 * Providers, Application: handles PrepareTurnQuery. The model and the effort are ModelChoice's: one
 * the provider does not offer becomes its default, a level the model refuses its program's own.
 */
#[AsQueryHandler]
final readonly class PrepareTurnHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
		private Secrets $secrets,
		private ModelChoice $choice,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 */
	public function __invoke(PrepareTurnQuery $query): PreparedTurn
	{
		$provider = $this->providers->findByKey($query->key) ?? throw ProviderNotReady::unknown($query->key);
		$kind = $provider->credentialKind();
		$encrypted = $provider->encryptedCredential();
		if (null === $kind || null === $encrypted) {
			throw ProviderNotReady::noCredential($query->key);
		}
		$program = $this->programs->for($provider->kind());

		$request = $query->request;
		if ($request->light) {
			$model = $program->lightModel();
		} else {
			$model = $this->choice->model($provider, $request->model);
			$request = $request->withEffort($this->choice->effort($provider, $model, $request->effort));
		}

		return new PreparedTurn($program->turnCommand($request, $model), $program->turnFiles($request), $program->credentialVariable($kind), $this->secrets->decrypt($encrypted));
	}
}
