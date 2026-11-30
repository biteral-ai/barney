<?php

declare(strict_types=1);

namespace App\Tests\Providers\Domain;

use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderId;
use App\Providers\Domain\Provider\ProviderKind;
use PHPUnit\Framework\TestCase;

/**
 * Protects what a provider says it spent: each turn's cost added to its month and its day (UTC),
 * both starting again from zero in the next one, and a cost that is not one refused.
 */
final class ProviderSpendingTest extends TestCase
{
	public function testSpendingIsCountedPerMonthAndPerDayInUtc(): void
	{
		$provider = Provider::add(ProviderId::generate(), 'gemini', 'Gemini', ProviderKind::OpencodeGoogle, '1.19.6', str_repeat('a', 64), new \DateTimeImmutable('2026-11-01 08:00', new \DateTimeZone('UTC')));
		$at = static fn (string $when): \DateTimeImmutable => new \DateTimeImmutable($when, new \DateTimeZone('UTC'));

		$provider->spend(1.25, $at('2026-11-29 10:00'));
		$provider->spend(0.5, $at('2026-11-30 09:00'));
		$provider->spend(0.25, $at('2026-11-30 23:30'));
		self::assertEqualsWithDelta(2.0, $provider->spentThisMonth($at('2026-11-30 23:59')), 1e-9);
		self::assertEqualsWithDelta(0.75, $provider->spentToday($at('2026-11-30 23:59')), 1e-9);
		self::assertSame(0.0, $provider->spentToday($at('2026-12-01 00:01')), 'a new day starts from zero');
		self::assertSame(0.0, $provider->spentThisMonth($at('2026-12-01 00:01')), 'a new month starts from zero');
		self::assertEqualsWithDelta(0.75, $provider->spentToday(new \DateTimeImmutable('2026-12-01 00:30', new \DateTimeZone('Europe/Madrid'))), 1e-9, 'the day is UTC\'s, wherever the clock is read');

		$provider->spend(0.1, $at('2026-12-01 00:02'));
		self::assertEqualsWithDelta(0.1, $provider->spentThisMonth($at('2026-12-01 00:03')), 1e-9);
		self::assertSame('2026-11-29', $provider->spendingSince()?->format('Y-m-d'));
	}

	public function testACostThatIsNotOneIsRefused(): void
	{
		$provider = Provider::add(ProviderId::generate(), 'gemini', 'Gemini', ProviderKind::OpencodeGoogle, '1.19.6', str_repeat('a', 64), new \DateTimeImmutable());

		$this->expectException(\InvalidArgumentException::class);
		$provider->spend(-0.01, new \DateTimeImmutable());
	}
}
