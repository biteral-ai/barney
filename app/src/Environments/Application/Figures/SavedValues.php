<?php

declare(strict_types=1);

namespace App\Environments\Application\Figures;

/**
 * Environments, Application: reads the values of figures saved as JSON, each of the type it must
 * be. A file cut short or changed by hand is refused, never half believed.
 *
 * @internal used by Figures and ProjectFigures only
 */
final class SavedValues
{
	/**
	 * @param array<mixed> $data
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function string(array $data, int|string $key): string
	{
		return is_string($data[$key] ?? null) ? $data[$key] : throw self::wrong($key);
	}

	/**
	 * @param array<mixed> $data
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function int(array $data, int|string $key): int
	{
		return is_int($data[$key] ?? null) ? $data[$key] : throw self::wrong($key);
	}

	/**
	 * @param array<mixed> $data
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function float(array $data, int|string $key): float
	{
		$value = $data[$key] ?? null;

		return is_int($value) || is_float($value) ? (float) $value : throw self::wrong($key);
	}

	/**
	 * @param array<mixed> $data
	 *
	 * @return array<mixed>
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function array(array $data, int|string $key): array
	{
		return is_array($data[$key] ?? null) ? $data[$key] : throw self::wrong($key);
	}

	private static function wrong(int|string $key): \InvalidArgumentException
	{
		return new \InvalidArgumentException('The saved figures have no valid "'.$key.'".');
	}
}
