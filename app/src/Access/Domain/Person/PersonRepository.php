<?php

declare(strict_types=1);

namespace App\Access\Domain\Person;

/**
 * Access, Domain: where people are kept.
 */
interface PersonRepository
{
	/**
	 * @throws DuplicateEmail
	 */
	public function add(Person $person): void;

	public function save(Person $person): void;

	public function find(PersonId $id): ?Person;

	public function findByEmail(EmailAddress $email): ?Person;

	/**
	 * Everyone, in the order they were first invited.
	 *
	 * @return list<Person>
	 */
	public function all(): array;

	/**
	 * The person holding the invitation with this fingerprint, expired or not.
	 */
	public function findByInvitation(string $invitationFingerprint): ?Person;
}
