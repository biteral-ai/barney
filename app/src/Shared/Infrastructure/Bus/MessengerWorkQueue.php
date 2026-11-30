<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\LongWork;
use App\Shared\Application\Bus\QuickWork;
use App\Shared\Application\Bus\Work;
use App\Shared\Application\Bus\WorkQueue;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Shared kernel, Infrastructure: WorkQueue on Messenger's work bus, routed to the `work`
 * transport (the database), where the worker picks it up.
 */
final readonly class MessengerWorkQueue implements WorkQueue
{
	public function __construct(private MessageBusInterface $workBus)
	{
	}

	public function queue(Work|QuickWork|LongWork $work, int $delaySeconds = 0): void
	{
		$this->workBus->dispatch($work, $delaySeconds > 0 ? [new DelayStamp($delaySeconds * 1000)] : []);
	}
}
