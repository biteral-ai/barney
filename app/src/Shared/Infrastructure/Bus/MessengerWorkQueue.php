<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\QuickWork;
use App\Shared\Application\Bus\Work;
use App\Shared\Application\Bus\WorkQueue;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Shared kernel, Infrastructure: WorkQueue on Messenger's work bus, routed to the `work`
 * transport (the database), where the worker picks it up.
 */
final readonly class MessengerWorkQueue implements WorkQueue
{
	public function __construct(private MessageBusInterface $workBus)
	{
	}

	public function queue(Work|QuickWork $work): void
	{
		$this->workBus->dispatch($work);
	}
}
