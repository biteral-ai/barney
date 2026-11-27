<?php

declare(strict_types=1);

namespace App\Shared\Domain\Identifier;

/**
 * Shared kernel, Domain: the base of every aggregate's typed id.
 *
 * Every aggregate is identified by a UUID v7 (time-ordered, so ids sort by creation and index
 * well), wrapped in a class of its own (`ItemId`, `ProjectId`) so that an item's id can never be
 * passed where a project's is expected. Pure PHP: generation and validation are done here, not
 * by a framework component, to keep the Domain framework-free.
 */
abstract class Uuid implements \Stringable
{
	private const string PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

	final private function __construct(private readonly string $value)
	{
	}

	/**
	 * A new UUID v7: 48 bits of Unix time in milliseconds, then random bits (RFC 9562).
	 */
	public static function generate(): static
	{
		$milliseconds = (int) floor(microtime(true) * 1000);
		$bytes = substr(pack('J', $milliseconds), 2).random_bytes(10);
		$bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x70);
		$bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
		$hex = bin2hex($bytes);

		return new static(substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20));
	}

	/**
	 * @throws \InvalidArgumentException when the string is not a UUID
	 */
	public static function fromString(string $value): static
	{
		$value = strtolower($value);
		if (1 !== preg_match(self::PATTERN, $value)) {
			throw new \InvalidArgumentException('Not a UUID: '.$value);
		}

		return new static($value);
	}

	public function equals(self $other): bool
	{
		return $other instanceof static && $other->value === $this->value;
	}

	public function toString(): string
	{
		return $this->value;
	}

	public function __toString(): string
	{
		return $this->value;
	}
}
