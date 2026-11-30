<?php

declare(strict_types=1);

namespace App\Access\Domain\Person;

/**
 * Access, Domain: the email address a person signs in with.
 *
 * Kept lowercase and trimmed so that the same address typed two ways is one person. The check is
 * deliberately loose (something, an at sign, something with a dot): Barney never sends mail to it,
 * it is a name to sign in with.
 */
final readonly class EmailAddress
{
	private function __construct(public string $value)
	{
	}

	/**
	 * @throws \InvalidArgumentException when the text is not an email address
	 */
	public static function fromString(string $text): self
	{
		$value = strtolower(trim($text));
		if (strlen($value) > 180 || 1 !== preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/D', $value)) {
			throw new \InvalidArgumentException('That is not an email address.');
		}

		return new self($value);
	}
}
