<?php

declare(strict_types=1);

namespace App\Shared\Domain\Identifier;

/**
 * Shared kernel, Domain: the short name (key) of something a person named, made from that name, so
 * nobody has to choose one: "Office NAS #2" gives `office-nas-2`. A host's and a project's keys
 * are made this way, and an AI provider's.
 *
 * Accents and other scripts are written in Latin letters where they can be, then everything that
 * is not a letter or a digit becomes one dash. A key starts with a letter, so a name starting
 * with a digit is prefixed with the fallback (`host-2nd-floor`), and a name with nothing usable
 * left is the fallback itself. A key already taken gets the first free number (`sarge-2`). At most
 * 40 characters, the number included. Keys never change once made, so renaming leaves them as
 * they are.
 */
final class KeyFromName
{
	public const int MAXIMUM_LENGTH = 40;

	/**
	 * @param string                 $fallback what the key is of (`host`, `project`): a valid key itself
	 * @param callable(string): bool $isTaken  whether a key is already in use
	 */
	public static function make(string $name, string $fallback, callable $isTaken): string
	{
		if (1 !== preg_match('/^[a-z][a-z0-9-]*$/D', $fallback)) {
			throw new \InvalidArgumentException('The fallback of a key must be a key itself.');
		}
		$latin = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name);
		$base = trim((string) preg_replace('/[^a-z0-9]+/', '-', \is_string($latin) ? $latin : strtolower($name)), '-');
		if ('' === $base) {
			$base = $fallback;
		} elseif (1 !== preg_match('/^[a-z]/', $base)) {
			$base = $fallback.'-'.$base;
		}

		for ($number = 1;; ++$number) {
			$suffix = 1 === $number ? '' : '-'.$number;
			$key = rtrim(substr($base, 0, self::MAXIMUM_LENGTH - \strlen($suffix)), '-').$suffix;
			if (!$isTaken($key)) {
				return $key;
			}
		}
	}
}
