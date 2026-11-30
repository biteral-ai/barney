<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Application\Port\CredentialRefusedByProvider;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Application\Port\Secrets;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: does CheckCredentialWork. Asks the provider, with the credential, for
 * the models its account offers (ProgramCatalog): a listing replaces the provider's models and
 * clears a refusal; a refusal is kept as a turn's would be; anything else (the provider down, an
 * answer Barney cannot read) is kept as the check's problem, with the last listing left as it was.
 * Every outcome ends the check, the check breaking included, so the page following it never waits
 * forever.
 */
#[AsWorkHandler]
final readonly class CheckCredentialWorkHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
		private Secrets $secrets,
		private Clock $clock,
	) {
	}

	public function __invoke(CheckCredentialWork $work): void
	{
		$provider = $this->providers->findByKey($work->key);
		if (null === $provider) {
			return;
		}
		$kind = $provider->credentialKind();
		$encrypted = $provider->encryptedCredential();
		try {
			if (null === $kind || null === $encrypted) {
				throw new \RuntimeException('The provider has no credential to check.');
			}
			$models = $this->programs->for($provider->kind())->listModels($kind, $this->secrets->decrypt($encrypted));
			$provider->modelsListed($models, $this->clock->now());
		} catch (CredentialRefusedByProvider $refused) {
			$provider->checkRefused($this->clock->now(), $refused->getMessage());
		} catch (\RuntimeException|\InvalidArgumentException $failure) {
			$provider->checkFailed($failure->getMessage());
		} catch (\Throwable $failure) {
			// Not the provider's answer: the check itself broke. It still ends, and the failure
			// goes on to the `failed` transport.
			$provider->checkFailed('The check could not run: '.$failure->getMessage());

			throw $failure;
		} finally {
			$this->providers->save($provider);
		}
	}
}
