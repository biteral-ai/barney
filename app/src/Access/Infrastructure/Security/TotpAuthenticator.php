<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use App\Access\Application\Port\Authenticator;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Psr\Clock\ClockInterface;

/**
 * Access, Infrastructure: time-based one-time codes (RFC 6238) as authenticator apps implement
 * them: SHA-1, six digits, a new code every 30 seconds. The same parameters as SecurityPerson
 * gives the sign-in check, and the same tolerance (config/packages/scheb_2fa.yaml): the code
 * before or after the current one is accepted, for a phone whose clock is a little off.
 */
final readonly class TotpAuthenticator implements Authenticator
{
	public const string ISSUER = 'Barney';
	private const int LEEWAY_SECONDS = 29;

	public function __construct(private ClockInterface $clock)
	{
	}

	public function newSecret(): string
	{
		return Base32::encodeUpperUnpadded(random_bytes(20));
	}

	public function matches(#[\SensitiveParameter] string $secret, string $code): bool
	{
		$code = (string) preg_replace('/\s+/', '', $code);
		if (1 !== preg_match('/^\d{6}$/D', $code) || '' === $secret) {
			return false;
		}

		return TOTP::createFromSecret($secret, $this->clock)->verify($code, null, self::LEEWAY_SECONDS);
	}

	public function enrolmentUri(#[\SensitiveParameter] string $secret, string $accountName): string
	{
		\assert('' !== $secret && '' !== $accountName);
		$totp = TOTP::createFromSecret($secret, $this->clock);
		$totp->setLabel($accountName);
		$totp->setIssuer(self::ISSUER);

		return $totp->getProvisioningUri();
	}
}
