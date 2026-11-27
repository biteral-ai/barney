<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Persistence;

use App\Access\Domain\Person\DuplicateEmail;
use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\Person;
use App\Access\Domain\Person\PersonId;
use App\Access\Domain\Person\PersonRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Access, Infrastructure: people in the database (table `access_person`).
 */
final readonly class DoctrinePersonRepository implements PersonRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function add(Person $person): void
	{
		if (null !== $this->findByEmail($person->email())) {
			throw DuplicateEmail::of($person->email());
		}
		$this->entities->persist($person);
		$this->entities->flush();
	}

	public function save(Person $person): void
	{
		$this->entities->flush();
	}

	public function find(PersonId $id): ?Person
	{
		return $this->entities->find(Person::class, $id);
	}

	public function findByEmail(EmailAddress $email): ?Person
	{
		return $this->entities->getRepository(Person::class)->findOneBy(['email' => $email->value]);
	}

	public function findByInvitation(string $invitationFingerprint): ?Person
	{
		return $this->entities->getRepository(Person::class)->findOneBy(['invitationFingerprint' => $invitationFingerprint]);
	}

	public function all(): array
	{
		return array_values($this->entities->getRepository(Person::class)->findBy([], ['createdAt' => 'ASC']));
	}
}
