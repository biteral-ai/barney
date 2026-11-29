<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Providers\Application\Command\ProviderNotReady;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Port\Secrets;

/**
 * Providers, Application: handles PrepareTurnQuery.
 */
#[AsQueryHandler]
final readonly class PrepareTurnHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
		private Secrets $secrets,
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

		$model = $query->request->light ? $program->lightModel() : $provider->model();

		return new PreparedTurn($program->turnCommand($query->request, $model), $program->turnFiles($query->request), $program->credentialVariable($kind), $this->secrets->decrypt($encrypted));
	}
}
