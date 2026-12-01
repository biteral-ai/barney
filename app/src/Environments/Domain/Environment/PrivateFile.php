<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: a file the project needs that is not in its repository (an `.env` of
 * secrets), kept by Barney and put in the clone before each step
 * (docs/decisions/2026-12-01-private-files.md). Its contents are held sealed (`sealed`, from the
 * Secrets port): the Domain never sees them.
 *
 * Invariants: the path is a ClonePath; the sealed contents are not empty.
 */
final readonly class PrivateFile
{
	/** The most a private file holds, in bytes, checked before it is sealed. */
	public const int MAX_BYTES = 65536;

	public string $path;

	/**
	 * @throws \InvalidArgumentException
	 */
	public function __construct(string $path, public string $sealed, public \DateTimeImmutable $savedAt)
	{
		$this->path = ClonePath::clean($path);
		if ('' === $sealed) {
			throw new \InvalidArgumentException('A private file holds something.');
		}
	}

	/**
	 * @return array{path: string, sealed: string, savedAt: string}
	 */
	public function toArray(): array
	{
		return ['path' => $this->path, 'sealed' => $this->sealed, 'savedAt' => $this->savedAt->format(\DATE_ATOM)];
	}

	/**
	 * @param array<mixed> $stored
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function fromArray(array $stored): self
	{
		$text = static fn (string $key): string => \is_string($stored[$key] ?? null) ? $stored[$key] : '';
		try {
			$savedAt = new \DateTimeImmutable($text('savedAt'));
		} catch (\Exception) {
			throw new \InvalidArgumentException('A private file\'s date is not a date.');
		}

		return new self($text('path'), $text('sealed'), $savedAt);
	}
}
