<?php

declare(strict_types=1);

namespace App\Backups\Domain;

/**
 * Backups, Domain: a backup's name, its folder in the bucket: the moment it was made, in UTC,
 * as `2026-11-28-104500`. Names sort as the backups' order.
 */
final readonly class BackupName
{
	private const string FORMAT = 'Y-m-d-His';

	private function __construct(public string $value)
	{
	}

	public static function at(\DateTimeImmutable $moment): self
	{
		return new self($moment->setTimezone(new \DateTimeZone('UTC'))->format(self::FORMAT));
	}

	/**
	 * @throws \InvalidArgumentException when it is not a backup's name
	 */
	public static function fromString(string $value): self
	{
		if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}-\d{6}$/D', $value) || false === \DateTimeImmutable::createFromFormat('!'.self::FORMAT, $value, new \DateTimeZone('UTC'))) {
			throw new \InvalidArgumentException('Not a backup\'s name.');
		}

		return new self($value);
	}

	public function moment(): \DateTimeImmutable
	{
		$moment = \DateTimeImmutable::createFromFormat('!'.self::FORMAT, $this->value, new \DateTimeZone('UTC'));
		\assert($moment instanceof \DateTimeImmutable);

		return $moment;
	}
}
