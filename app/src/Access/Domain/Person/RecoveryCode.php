<?php

declare(strict_types=1);

namespace App\Access\Domain\Person;

/**
 * Access, Domain: the shape of a recovery code, the one-time code a person types when they
 * do not have their authenticator app.
 *
 * Twelve characters from an alphabet without look-alikes (no 0, O, 1, I, L), shown in groups of
 * four: about 59 bits, far beyond guessing through a sign-in form that allows a few tries. A code
 * is compared in a normal form, so that spaces, dashes and lowercase do not matter when typed.
 */
final class RecoveryCode
{
	private const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
	private const int LENGTH = 12;

	public static function generate(): string
	{
		$code = '';
		for ($i = 0; $i < self::LENGTH; ++$i) {
			$code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
		}

		return implode('-', str_split($code, 4));
	}

	public static function normalise(string $typed): string
	{
		return strtoupper((string) preg_replace('/[\s-]+/', '', $typed));
	}

	/**
	 * Whether the text has the shape of a recovery code at all (an authenticator code never does).
	 */
	public static function looksLikeOne(string $typed): bool
	{
		return self::LENGTH === strlen(self::normalise($typed));
	}
}
