<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\Person;
use App\Access\Domain\Person\PersonId;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;
use App\Shared\Domain\Time\Clock;

/**
 * Access, Application: handles InvitePersonCommand.
 *
 * The token is 32 random bytes; only its fingerprint is stored, so the database never holds a
 * working setup link. The link works for one hour: long enough to follow it, short enough that a
 * forgotten one is harmless. Inviting an existing person closes their old access at once
 * (Person::invite), which is the answer to a lost phone.
 */
#[AsCommandHandler]
final readonly class InvitePersonHandler
{
	public const string VALID_FOR = 'PT1H';

	public function __construct(
		private PersonRepository $people,
		private Secrets $secrets,
		private Clock $clock,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the email is not valid, or a new person has no name
	 */
	public function __invoke(InvitePersonCommand $command): string
	{
		$email = EmailAddress::fromString($command->email);
		$now = $this->clock->now();
		$token = bin2hex(random_bytes(32));
		$expiresAt = $now->add(new \DateInterval(self::VALID_FOR));

		$person = $this->people->findByEmail($email);
		if (null === $person) {
			$person = Person::register(PersonId::generate(), $email, $command->name ?? '', $now);
			$person->invite($this->secrets->fingerprint($token), $expiresAt);
			$this->people->add($person);

			return $token;
		}
		$person->invite($this->secrets->fingerprint($token), $expiresAt);
		$this->people->save($person);

		return $token;
	}
}
