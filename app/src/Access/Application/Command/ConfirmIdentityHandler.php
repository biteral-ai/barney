<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Access\Application\Port\Authenticator;
use App\Access\Application\Port\ConfirmationThrottle;
use App\Access\Application\Port\PasswordHasher;
use App\Access\Application\Port\SecondStep;
use App\Access\Application\Port\UsedCodes;
use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;

/**
 * Access, Application: handles ConfirmIdentityCommand. The authenticator's code must be the one
 * the person's app shows now: what a stolen session lacks is the phone. An installation that asks
 * for no code (SecondStep, development only) asks for the password instead. Every try counts
 * against a small allowance (ConfirmationThrottle), so neither can be guessed through here; an
 * unknown person, a wrong code and a wrong password are refused alike.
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
		private UsedCodes $usedCodes,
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
		$code = $this->secondStep->isRequired();
		if (null === $person || !$person->canSignIn()) {
			throw IdentityNotConfirmed::wrong($code);
		}
		if ($code) {
			$secret = $person->authenticatorSecret();
			if (null === $secret || !$this->authenticator->matches($this->secrets->decrypt($secret), trim($command->code))) {
				throw IdentityNotConfirmed::wrong($code);
			}
			// A code works once: the one that signed them in, or confirmed something else, is refused.
			if (!$this->usedCodes->spend($command->email, $command->code)) {
				throw IdentityNotConfirmed::wrong($code);
			}

			return;
		}
		$hash = $person->passwordHash();
		if (null === $hash || !$this->hasher->verify($hash, $command->password)) {
			throw IdentityNotConfirmed::wrong($code);
		}
	}
}
