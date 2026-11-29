<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;

/**
 * Providers, Application: handles SetProviderCredentialCommand. The credential is encrypted
 * before it is stored. Only a kind the provider's program can be paid with is taken: another would
 * be stored and then fail every turn.
 */
#[AsCommandHandler]
final readonly class SetProviderCredentialHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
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
		$this->store($provider, $command->kind, $command->credential);
		$this->providers->save($provider);
	}

	/**
	 * Checks the credential (a kind the provider's program takes, and the look of a token or key)
	 * and puts it on the provider, encrypted. Saving is the caller's.
	 *
	 * @throws \InvalidArgumentException
	 */
	public function store(Provider $provider, string $kindName, #[\SensitiveParameter] string $credential): void
	{
		$kind = CredentialKind::tryFrom($kindName) ?? throw new \InvalidArgumentException('A credential is a subscription-token or an api-key.');
		if (!\in_array($kind, $this->programs->for($provider->kind())->credentialKinds(), true)) {
			throw new \InvalidArgumentException('This AI provider\'s program cannot be paid with a '.$kind->value.'.');
		}
		$credential = trim($credential);
		if (1 !== preg_match('/^[A-Za-z0-9_\-]{20,400}$/', $credential)) {
			throw new \InvalidArgumentException('That does not look like a token or a key.');
		}
		$provider->setCredential($kind, $this->secrets->encrypt($credential));
	}
}
