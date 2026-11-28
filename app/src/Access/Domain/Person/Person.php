<?php

declare(strict_types=1);

namespace App\Access\Domain\Person;

/**
 * Access, Domain: the aggregate for one person who may sign in to Barney.
 *
 * A person is invited with a one-time setup link. Following it, they choose a password and add
 * an authenticator app; only then can they sign in, and every sign-in asks for both. Barney never
 * stores anything it could sign in with: the password is a hash, the authenticator secret is
 * encrypted, and the invitation and the recovery codes are fingerprints.
 *
 * Invariants:
 * - Nobody signs in without both a password and an authenticator: the two are set together, by
 *   completeSetup, and never one without the other.
 * - An invitation works once, and only until it expires.
 * - Inviting again takes away the old password, authenticator and recovery codes: it is how a
 *   lost phone is handled, and the old credentials must stop working at that moment.
 * - A recovery code works once.
 *
 * A person may have a profile image: a file Barney named in the installation's bucket (Storage's
 * `profile-images` folder).
 */
class Person
{
	private string $email;

	private ?string $passwordHash = null;

	private ?string $authenticatorSecret = null;

	/** @var list<string> */
	private array $recoveryCodeFingerprints = [];

	private ?string $invitationFingerprint = null;

	private ?\DateTimeImmutable $invitationExpiresAt = null;

	private ?\DateTimeImmutable $setupCompletedAt = null;

	/** Counts every change of what the person signs in with (see credentialsVersion). */
	private int $credentialsVersion = 0;

	private ?string $image = null;

	private function __construct(
		private PersonId $id,
		EmailAddress $email,
		private string $name,
		private \DateTimeImmutable $createdAt,
	) {
		$this->email = $email->value;
	}

	/**
	 * @throws \InvalidArgumentException when the name is empty
	 */
	public static function register(PersonId $id, EmailAddress $email, string $name, \DateTimeImmutable $now): self
	{
		$name = trim($name);
		if ('' === $name) {
			throw new \InvalidArgumentException('A person needs a name.');
		}

		return new self($id, $email, $name, $now);
	}

	/**
	 * Issues a setup link and takes away whatever the person could sign in with before.
	 */
	public function invite(string $invitationFingerprint, \DateTimeImmutable $expiresAt): void
	{
		$this->passwordHash = null;
		$this->authenticatorSecret = null;
		$this->recoveryCodeFingerprints = [];
		$this->setupCompletedAt = null;
		++$this->credentialsVersion;
		$this->invitationFingerprint = $invitationFingerprint;
		$this->invitationExpiresAt = $expiresAt;
	}

	public function hasValidInvitation(string $invitationFingerprint, \DateTimeImmutable $now): bool
	{
		return null !== $this->invitationFingerprint
			&& null !== $this->invitationExpiresAt
			&& hash_equals($this->invitationFingerprint, $invitationFingerprint)
			&& $now < $this->invitationExpiresAt;
	}

	/**
	 * Uses the invitation: sets the password, the authenticator and the recovery codes together.
	 *
	 * @param list<string> $recoveryCodeFingerprints
	 *
	 * @throws InvitationNotValid
	 */
	public function completeSetup(
		string $invitationFingerprint,
		string $passwordHash,
		string $encryptedAuthenticatorSecret,
		array $recoveryCodeFingerprints,
		\DateTimeImmutable $now,
	): void {
		if (!$this->hasValidInvitation($invitationFingerprint, $now)) {
			throw InvitationNotValid::create();
		}
		$this->passwordHash = $passwordHash;
		$this->authenticatorSecret = $encryptedAuthenticatorSecret;
		$this->recoveryCodeFingerprints = $recoveryCodeFingerprints;
		$this->setupCompletedAt = $now;
		++$this->credentialsVersion;
		$this->invitationFingerprint = null;
		$this->invitationExpiresAt = null;
	}

	public function canSignIn(): bool
	{
		return null !== $this->setupCompletedAt && null !== $this->passwordHash && null !== $this->authenticatorSecret;
	}

	public function holdsRecoveryCode(string $fingerprint): bool
	{
		foreach ($this->recoveryCodeFingerprints as $held) {
			if (hash_equals($held, $fingerprint)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Spends a recovery code. Answers false when the person does not hold it (any more).
	 */
	public function useRecoveryCode(string $fingerprint): bool
	{
		if (!$this->holdsRecoveryCode($fingerprint)) {
			return false;
		}
		$this->recoveryCodeFingerprints = array_values(array_filter(
			$this->recoveryCodeFingerprints,
			static fn (string $held): bool => !hash_equals($held, $fingerprint),
		));

		return true;
	}

	public function id(): PersonId
	{
		return $this->id;
	}

	public function email(): EmailAddress
	{
		return EmailAddress::fromString($this->email);
	}

	public function name(): string
	{
		return $this->name;
	}

	/**
	 * The person's profile image is now this file of the bucket's `profile-images` folder (null: none).
	 */
	public function showImage(?string $file): void
	{
		$this->image = $file;
	}

	public function image(): ?string
	{
		return $this->image;
	}

	public function passwordHash(): ?string
	{
		return $this->passwordHash;
	}

	/**
	 * The authenticator secret as stored: encrypted.
	 */
	public function authenticatorSecret(): ?string
	{
		return $this->authenticatorSecret;
	}

	public function recoveryCodesLeft(): int
	{
		return count($this->recoveryCodeFingerprints);
	}

	/**
	 * Changes whenever what the person signs in with changes, so that an open session made with
	 * the old credentials can be recognised and closed. A counter, not a time: it must read the
	 * same from memory and from the database.
	 */
	public function credentialsVersion(): string
	{
		return (string) $this->credentialsVersion;
	}

	public function createdAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}
}
