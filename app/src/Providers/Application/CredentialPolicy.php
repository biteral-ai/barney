<?php

declare(strict_types=1);

namespace App\Providers\Application;

use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\Provider;
use App\Shared\Application\Port\Secrets;

/**
 * Providers, Application: what a provider's credential must be, and how it is kept: a kind its
 * program can be paid with (another would be stored and then fail every turn), the look of a token
 * or a key, and only ever encrypted, its last four characters kept apart to tell it by. Used when a provider is added and when its credential changes.
 */
final readonly class CredentialPolicy
{
	public function __construct(
		private AgentPrograms $programs,
		private Secrets $secrets,
	) {
	}

	/**
	 * Checks the credential and puts it on the provider, encrypted. Saving is the caller's.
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
		if (1 !== preg_match('/^[A-Za-z0-9_\-]{20,400}$/D', $credential)) {
			throw new \InvalidArgumentException('That does not look like a token or a key.');
		}
		$provider->setCredential($kind, $this->secrets->encrypt($credential), substr($credential, -4));
	}
}
