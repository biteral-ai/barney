<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use App\Access\Application\Port\PasswordHasher;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Access, Infrastructure: hashes passwords with the hasher Symfony's security layer checks them
 * with at sign-in (config/packages/security.yaml), so the two can never disagree.
 */
final readonly class SymfonyPasswordHasher implements PasswordHasher
{
	public function __construct(private PasswordHasherFactoryInterface $hashers)
	{
	}

	public function hash(#[\SensitiveParameter] string $password): string
	{
		return $this->hashers->getPasswordHasher(SecurityPerson::class)->hash($password);
	}

	public function verify(string $hash, #[\SensitiveParameter] string $password): bool
	{
		return $this->hashers->getPasswordHasher(SecurityPerson::class)->verify($hash, $password);
	}
}
