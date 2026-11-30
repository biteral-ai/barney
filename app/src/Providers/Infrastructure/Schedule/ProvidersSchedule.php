<?php

declare(strict_types=1);

namespace App\Providers\Infrastructure\Schedule;

use App\Providers\Application\Command\RefreshModelsCommand;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Providers, Infrastructure: once a day, RefreshModelsCommand, so every provider's models and
 * credential are checked again. Consumed by the quick worker (transport `scheduler_providers`).
 */
#[AsSchedule('providers')]
final readonly class ProvidersSchedule implements ScheduleProviderInterface
{
	public function getSchedule(): Schedule
	{
		return new Schedule()->add(RecurringMessage::every('1 day', new RefreshModelsCommand()));
	}
}
