<?php

declare(strict_types=1);

namespace App\Backups\Domain\Plan;

/**
 * Backups, Domain: how often the installation is backed up.
 */
enum Frequency: string
{
	case Hourly = 'hourly';
	case Daily = 'daily';
	case Weekly = 'weekly';

	/**
	 * The time from one backup's start to the next.
	 */
	public function interval(): \DateInterval
	{
		return new \DateInterval(match ($this) {
			self::Hourly => 'PT1H',
			self::Daily => 'P1D',
			self::Weekly => 'P7D',
		});
	}
}
