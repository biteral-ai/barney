<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Domain\Identifier\KeyFromName;
use PHPUnit\Framework\TestCase;

/**
 * Protects the keys made from names (hosts, projects, providers): always a valid key, whatever
 * the name, and never one already taken.
 */
final class KeyFromNameTest extends TestCase
{
	public function testANameBecomesItsKey(): void
	{
		self::assertSame('sarge', self::key('Sarge'));
		self::assertSame('office-nas-2', self::key('  Office NAS #2 '));
		self::assertSame('cafe-con-leche', self::key('Café con leche'));
		self::assertSame('host-2nd-floor', self::key('2nd floor'), 'a key starts with a letter');
		self::assertSame('host', self::key('!!!'), 'nothing usable left: the fallback');
		self::assertSame('host', self::key(''));
	}

	public function testATakenKeyGetsTheFirstFreeNumber(): void
	{
		self::assertSame('sarge-2', self::key('Sarge', ['sarge']));
		self::assertSame('sarge-3', self::key('Sarge', ['sarge', 'sarge-2']));
		self::assertSame('host-2', self::key('', ['host']));
	}

	public function testALongNameIsCutWithRoomForItsNumber(): void
	{
		$name = str_repeat('word ', 20);
		$first = self::key($name);
		$second = self::key($name, [$first]);

		self::assertLessThanOrEqual(KeyFromName::MAXIMUM_LENGTH, \strlen($first));
		self::assertLessThanOrEqual(KeyFromName::MAXIMUM_LENGTH, \strlen($second));
		self::assertStringEndsWith('-2', $second);
		foreach ([$first, $second] as $key) {
			self::assertMatchesRegularExpression('/^[a-z][a-z0-9-]{0,39}$/D', $key);
			self::assertStringNotContainsString('--', $key);
		}
	}

	/**
	 * @param list<string> $taken
	 */
	private static function key(string $name, array $taken = []): string
	{
		return KeyFromName::make($name, 'host', static fn (string $key): bool => \in_array($key, $taken, true));
	}
}
