<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\Person;
use App\Access\Domain\Person\PersonId;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Port\Secrets;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Access, Infrastructure: gives Symfony's security layer the people who may sign in.
 *
 * A person who has not finished their setup does not exist as far as signing in goes: the answer
 * is the same as for an unknown email, so the sign-in form tells a stranger nothing.
 *
 * @implements UserProviderInterface<SecurityPerson>
 */
final readonly class PersonUserProvider implements UserProviderInterface
{
	public function __construct(
		private PersonRepository $people,
		private Secrets $secrets,
	) {
	}

	public function loadUserByIdentifier(string $identifier): UserInterface
	{
		try {
			$person = $this->people->findByEmail(EmailAddress::fromString($identifier));
		} catch (\InvalidArgumentException) {
			$person = null;
		}

		return $this->securityPerson($person);
	}

	public function refreshUser(UserInterface $user): UserInterface
	{
		if (!$user instanceof SecurityPerson) {
			throw new UnsupportedUserException();
		}

		return $this->securityPerson($this->people->find(PersonId::fromString($user->id)));
	}

	public function supportsClass(string $class): bool
	{
		return SecurityPerson::class === $class;
	}

	private function securityPerson(?Person $person): SecurityPerson
	{
		if (null === $person || !$person->canSignIn()) {
			throw new UserNotFoundException();
		}

		return new SecurityPerson(
			$person->id()->toString(),
			$person->email()->value,
			$person->name(),
			$person->credentialsVersion(),
			$person->passwordHash(),
			$this->secrets->decrypt((string) $person->authenticatorSecret()),
		);
	}
}
