<?php

declare(strict_types=1);

namespace App\Tests\Backups;

use App\Backups\Domain\Plan\BackupPlan;
use App\Backups\Domain\Plan\Frequency;
use PHPUnit\Framework\TestCase;

/**
 * Protects the backup plan's rules: it starts daily, keeping the last 7, and off; it cannot be
 * turned on without a passphrase (a backup that cannot be restored is no backup); it keeps 1 to
 * 365 or all; a backup is due at its frequency, and within the hour after one that failed.
 */
final class BackupPlanTest extends TestCase
{
	public function testItStartsDailyKeepingSevenAndOff(): void
	{
		$plan = BackupPlan::default();

		self::assertSame([Frequency::Daily, 7, false], [$plan->frequency(), $plan->keep(), $plan->isEnabled()]);
	}

	public function testItCannotBeTurnedOnWithoutAPassphrase(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		BackupPlan::default()->plan(true, Frequency::Daily, 7);
	}

	public function testItKeepsOneTo365OrAll(): void
	{
		$plan = BackupPlan::default();
		$plan->plan(false, Frequency::Weekly, null);
		self::assertNull($plan->keep());

		$this->expectException(\InvalidArgumentException::class);
		$plan->plan(false, Frequency::Weekly, 0);
	}

	public function testABackupIsDueAtItsFrequencyAndSoonerAfterAFailure(): void
	{
		$plan = BackupPlan::default();
		$plan->protect('{"kdf":"argon2id13"}');
		$plan->plan(true, Frequency::Daily, 7);
		$start = new \DateTimeImmutable('2026-11-28 10:00:00 UTC');
		self::assertTrue($plan->isDue($start), 'The first one is due at once');

		$plan->started($start);
		$plan->succeeded('2026-11-28-100000', 'Backed up');
		self::assertFalse($plan->isDue($start->modify('+23 hours')));
		self::assertTrue($plan->isDue($start->modify('+24 hours')));

		$plan->started($start);
		$plan->failed('The bucket refused.');
		self::assertFalse($plan->isDue($start->modify('+59 minutes')));
		self::assertTrue($plan->isDue($start->modify('+1 hour')), 'A failed backup is tried again within the hour');
	}
}
