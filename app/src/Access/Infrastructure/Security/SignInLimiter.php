<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\AbstractRequestRateLimiter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Access, Infrastructure: how often a password may be tried (config/packages/rate_limiter.yaml),
 * three ways at once: per address, per account from one address, and per account from any
 * address. The last one is what Symfony's own limiter lacks: someone who changes address between
 * tries still runs out of them for the account. Emails are compared case-folded; keys are
 * keyed hashes, so no email or address is written to the store.
 */
final class SignInLimiter extends AbstractRequestRateLimiter
{
	public function __construct(
		#[Autowire(service: 'limiter.sign_in_address')]
		private readonly RateLimiterFactoryInterface $address,
		#[Autowire(service: 'limiter.sign_in_account_address')]
		private readonly RateLimiterFactoryInterface $accountAtAddress,
		#[Autowire(service: 'limiter.sign_in_account')]
		private readonly RateLimiterFactoryInterface $account,
		#[Autowire('%kernel.secret%')]
		#[\SensitiveParameter]
		private readonly string $secret,
	) {
	}

	/**
	 * A successful sign-in clears what the account spent from that address; the account's and
	 * the address's own counts stay, so a found password does not reopen the door to more guesses.
	 */
	public function reset(Request $request): void
	{
		$this->accountAtAddress->create($this->hash(self::account($request).'|'.$request->getClientIp()))->reset();
	}

	/**
	 * @return list<LimiterInterface>
	 */
	protected function getLimiters(Request $request): array
	{
		$account = self::account($request);

		return [
			$this->address->create($this->hash((string) $request->getClientIp())),
			$this->accountAtAddress->create($this->hash($account.'|'.$request->getClientIp())),
			$this->account->create($this->hash($account)),
		];
	}

	private static function account(Request $request): string
	{
		$email = $request->attributes->get(SecurityRequestAttributes::LAST_USERNAME, '');

		return mb_convert_case(trim(\is_string($email) ? $email : ''), \MB_CASE_FOLD, 'UTF-8');
	}

	private function hash(string $value): string
	{
		return substr(hash_hmac('sha256', $value, $this->secret), 0, 24);
	}
}
