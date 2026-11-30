<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use App\Access\Application\Port\SecondStep;
use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Condition\TwoFactorConditionInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Access, Infrastructure: lets a development installation sign in with the password alone, for
 * convenience (owner, 2026-11-27).
 *
 * Two keys must both be turned: the application runs in the `dev` environment, and the
 * installation's own `.env.local` says `BARNEY_DEV_PASSWORD_ONLY=1`. Anywhere else, or by default,
 * the second step is always asked. Every page shows a "dev" badge in development, so the weaker
 * door is never mistaken for the real one.
 */
final readonly class DevelopmentSecondStep implements TwoFactorConditionInterface, SecondStep
{
	public function __construct(
		#[Autowire('%kernel.environment%')]
		private string $environment,
		#[Autowire(env: 'bool:default::BARNEY_DEV_PASSWORD_ONLY')]
		private ?bool $passwordOnly,
	) {
	}

	public function shouldPerformTwoFactorAuthentication(AuthenticationContextInterface $context): bool
	{
		return $this->isRequired();
	}

	public function isRequired(): bool
	{
		return !('dev' === $this->environment && true === $this->passwordOnly);
	}
}
