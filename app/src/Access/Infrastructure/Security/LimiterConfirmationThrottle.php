<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use App\Access\Application\Port\ConfirmationThrottle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Access, Infrastructure: ConfirmationThrottle on the `identity_confirmation` limiter
 * (config/packages/rate_limiter.yaml), counted per person, keyed by a hash of the email.
 */
final readonly class LimiterConfirmationThrottle implements ConfirmationThrottle
{
	public function __construct(
		#[Autowire(service: 'limiter.identity_confirmation')]
		private RateLimiterFactoryInterface $limiters,
		#[Autowire('%kernel.secret%')]
		#[\SensitiveParameter]
		private string $secret,
	) {
	}

	public function allow(string $email): bool
	{
		return $this->limiters->create(substr(hash_hmac('sha256', $email, $this->secret), 0, 24))->consume()->isAccepted();
	}
}
