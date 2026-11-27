<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;

/**
 * Providers, Application: handles SetProviderCredentialCommand. The credential is encrypted
 * before it is stored.
 */
#[AsCommandHandler]
final readonly class SetProviderCredentialHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private Secrets $secrets,
	) {
	}

	/**
	 * @throws ProviderNotReady
	 * @throws \InvalidArgumentException
	 */
	public function __invoke(SetProviderCredentialCommand $command): void
	{
		$provider = $this->providers->findByKey($command->key) ?? throw ProviderNotReady::unknown($command->key);
		$kind = CredentialKind::tryFrom($command->kind) ?? throw new \InvalidArgumentException('A credential is a subscription-token or an api-key.');
		$credential = trim($command->credential);
		if (1 !== preg_match('/^[A-Za-z0-9_\-]{20,400}$/', $credential)) {
			throw new \InvalidArgumentException('That does not look like a token or a key.');
		}
		$provider->setCredential($kind, $this->secrets->encrypt($credential));
		$this->providers->save($provider);
	}
}
