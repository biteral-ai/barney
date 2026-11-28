<?php

declare(strict_types=1);

namespace App\Backups\Infrastructure\Schedule;

use App\Backups\Application\Command\CheckBackupsDue;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Backups, Infrastructure: every five minutes, CheckBackupsDue. Consumed by the quick worker
 * (transport `scheduler_backups`), so a long turn on the main worker never delays a backup. When
 * the backup is due is the plan's to say (BackupPlan::isDue), not the schedule's.
 */
#[AsSchedule('backups')]
final readonly class BackupsSchedule implements ScheduleProviderInterface
{
	public function getSchedule(): Schedule
	{
		return new Schedule()->add(RecurringMessage::every('5 minutes', new CheckBackupsDue()));
	}
}
