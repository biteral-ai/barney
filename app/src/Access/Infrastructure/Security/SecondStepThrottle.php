<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Access, Infrastructure: limits how many codes can be tried at the second step of signing in.
 *
 * A six-digit code has a million values; without a limit, someone holding a stolen password
 * could simply try them. Each person gets a few tries per window (the `second_step` limiter in
 * config/packages/rate_limiter.yaml), counted per person and not per connection, so changing
 * address does not help. A correct code clears the count.
 */
final readonly class SecondStepThrottle implements EventSubscriberInterface
{
	public function __construct(
		#[Autowire(service: 'limiter.second_step')]
		private RateLimiterFactoryInterface $limiters,
	) {
	}

	public static function getSubscribedEvents(): array
	{
		return [
			TwoFactorAuthenticationEvents::ATTEMPT => 'onAttempt',
			TwoFactorAuthenticationEvents::SUCCESS => 'onSuccess',
		];
	}

	public function onAttempt(TwoFactorAuthenticationEvent $event): void
	{
		$limit = $this->limiters->create($event->getToken()->getUserIdentifier())->consume();
		if (!$limit->isAccepted()) {
			throw new TooManyLoginAttemptsAuthenticationException((int) ceil(($limit->getRetryAfter()->getTimestamp() - time()) / 60));
		}
	}

	public function onSuccess(TwoFactorAuthenticationEvent $event): void
	{
		$this->limiters->create($event->getToken()->getUserIdentifier())->reset();
	}
}
