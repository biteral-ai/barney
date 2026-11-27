<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Access\Application\Port\Authenticator;
use App\Access\Application\Port\PasswordHasher;
use App\Access\Domain\Person\InvitationNotValid;
use App\Access\Domain\Person\PersonRepository;
use App\Access\Domain\Person\RecoveryCode;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;
use App\Shared\Domain\Time\Clock;

/**
 * Access, Application: handles CompleteSetupCommand.
 *
 * The code is checked before anything is stored: a setup that completed with an authenticator
 * that was not really added would lock the person out at their first sign-in.
 */
#[AsCommandHandler]
final readonly class CompleteSetupHandler
{
	public const int MINIMUM_PASSWORD_LENGTH = 12;
	public const int RECOVERY_CODES = 10;

	public function __construct(
		private PersonRepository $people,
		private PasswordHasher $hasher,
		private Authenticator $authenticator,
		private Secrets $secrets,
		private Clock $clock,
	) {
	}

	/**
	 * @return list<string> the recovery codes
	 *
	 * @throws InvitationNotValid
	 * @throws PasswordTooWeak
	 * @throws WrongAuthenticatorCode
	 */
	public function __invoke(CompleteSetupCommand $command): array
	{
		$now = $this->clock->now();
		$fingerprint = $this->secrets->fingerprint($command->token);
		$person = $this->people->findByInvitation($fingerprint);
		if (null === $person || !$person->hasValidInvitation($fingerprint, $now)) {
			throw InvitationNotValid::create();
		}
		if (mb_strlen($command->password) < self::MINIMUM_PASSWORD_LENGTH) {
			throw PasswordTooWeak::create(self::MINIMUM_PASSWORD_LENGTH);
		}
		if (!$this->authenticator->matches($command->authenticatorSecret, $command->code)) {
			throw WrongAuthenticatorCode::create();
		}

		$codes = [];
		for ($i = 0; $i < self::RECOVERY_CODES; ++$i) {
			$codes[] = RecoveryCode::generate();
		}
		$person->completeSetup(
			$fingerprint,
			$this->hasher->hash($command->password),
			$this->secrets->encrypt($command->authenticatorSecret),
			array_map(fn (string $code): string => $this->secrets->fingerprint(RecoveryCode::normalise($code)), $codes),
			$now,
		);
		$this->people->save($person);

		return $codes;
	}
}
