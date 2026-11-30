<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Schedule;

use App\Runs\Application\Command\ExpireStaleTurns;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Runs, Infrastructure: every five minutes, ExpireStaleTurns. Consumed by the quick worker
 * (transport `scheduler_runs`).
 */
#[AsSchedule('runs')]
final readonly class RunsSchedule implements ScheduleProviderInterface
{
	public function getSchedule(): Schedule
	{
		return new Schedule()->add(RecurringMessage::every('5 minutes', new ExpireStaleTurns()));
	}
}
