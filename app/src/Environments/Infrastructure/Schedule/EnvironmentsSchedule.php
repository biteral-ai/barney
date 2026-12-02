<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Schedule;

use App\Environments\Application\Command\ExpireStaleSteps;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Environments, Infrastructure: what Barney does by the clock for environments: every minute, the
 * steps whose worker went away are ended as failed. Consumed by the quick worker (transport
 * `scheduler_environments`).
 */
#[AsSchedule('environments')]
final readonly class EnvironmentsSchedule implements ScheduleProviderInterface
{
	public function getSchedule(): Schedule
	{
		return new Schedule()->add(RecurringMessage::every('1 minute', new ExpireStaleSteps()));
	}
}
