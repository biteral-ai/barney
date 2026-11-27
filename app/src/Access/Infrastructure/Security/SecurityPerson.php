<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Access, Infrastructure: a person as Symfony's security layer sees one.
 *
 * It is built from the Person aggregate for each request and is what the framework's interfaces
 * are implemented on, so that the Domain stays free of them. Only the id, the email, the name and
 * the credentials version are kept in the session; the password hash and the authenticator secret
 * are read again from the database on every request and never written to session storage.
 *
 * A session stays open only while the credentials version is the one it was opened with: inviting
 * a person again (a lost phone) closes their open sessions on their next request.
 */
final class SecurityPerson implements UserInterface, PasswordAuthenticatedUserInterface, TwoFactorInterface, EquatableInterface
{
	public function __construct(
		public readonly string $id,
		public readonly string $email,
		public readonly string $name,
		public readonly string $credentialsVersion,
		#[\SensitiveParameter]
		private ?string $passwordHash = null,
		#[\SensitiveParameter]
		private ?string $authenticatorSecret = null,
	) {
	}

	public function getUserIdentifier(): string
	{
		\assert('' !== $this->email);

		return $this->email;
	}

	public function getRoles(): array
	{
		return ['ROLE_USER'];
	}

	public function getPassword(): ?string
	{
		return $this->passwordHash;
	}

	public function isTotpAuthenticationEnabled(): bool
	{
		return null !== $this->authenticatorSecret;
	}

	public function getTotpAuthenticationUsername(): string
	{
		return $this->email;
	}

	public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
	{
		if (null === $this->authenticatorSecret) {
			return null;
		}

		return new TotpConfiguration($this->authenticatorSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
	}

	public function isEqualTo(UserInterface $user): bool
	{
		return $user instanceof self
			&& $user->id === $this->id
			&& $user->credentialsVersion === $this->credentialsVersion;
	}

	/**
	 * @return array{id: string, email: string, name: string, credentialsVersion: string}
	 */
	public function __serialize(): array
	{
		return ['id' => $this->id, 'email' => $this->email, 'name' => $this->name, 'credentialsVersion' => $this->credentialsVersion];
	}

	/**
	 * @param array{id: string, email: string, name: string, credentialsVersion: string} $data
	 */
	public function __unserialize(array $data): void
	{
		$this->id = $data['id'];
		$this->email = $data['email'];
		$this->name = $data['name'];
		$this->credentialsVersion = $data['credentialsVersion'];
		$this->passwordHash = null;
		$this->authenticatorSecret = null;
	}
}
