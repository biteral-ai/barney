<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Access\Application\Port\Authenticator;
use App\Access\Application\Port\ConfirmationThrottle;
use App\Access\Application\Port\PasswordHasher;
use App\Access\Application\Port\SecondStep;
use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;

/**
 * Access, Application: handles ConfirmIdentityCommand. The password must match the person's, and
 * the authenticator's code the one their app shows now, unless the installation asks for no code
 * (SecondStep). Every try counts against a small allowance (ConfirmationThrottle), so neither can
 * be guessed through here; an unknown person, a wrong password and a wrong code are refused alike.
 */
#[AsCommandHandler]
final readonly class ConfirmIdentityHandler
{
	public function __construct(
		private PersonRepository $people,
		private PasswordHasher $hasher,
		private Authenticator $authenticator,
		private SecondStep $secondStep,
		private ConfirmationThrottle $throttle,
		private Secrets $secrets,
	) {
	}

	/**
	 * @throws IdentityNotConfirmed
	 */
	public function __invoke(ConfirmIdentityCommand $command): void
	{
		if (!$this->throttle->allow(mb_strtolower(trim($command->email)))) {
			throw IdentityNotConfirmed::tooOften();
		}
		try {
			$person = $this->people->findByEmail(EmailAddress::fromString($command->email));
		} catch (\InvalidArgumentException) {
			$person = null;
		}
		$hash = $person?->passwordHash();
		if (null === $person || null === $hash || !$person->canSignIn() || !$this->hasher->verify($hash, $command->password)) {
			throw IdentityNotConfirmed::wrong();
		}
		if ($this->secondStep->isRequired()) {
			$secret = $person->authenticatorSecret();
			if (null === $secret || !$this->authenticator->matches($this->secrets->decrypt($secret), trim($command->code))) {
				throw IdentityNotConfirmed::wrong();
			}
		}
	}
}
