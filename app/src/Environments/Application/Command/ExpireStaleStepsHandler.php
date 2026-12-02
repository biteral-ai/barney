<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles ExpireStaleSteps. What a step left running on its host is
 * ended by the quick worker (EndLeftoverWork): this command's transaction never waits on a host.
 */
#[AsCommandHandler]
final readonly class ExpireStaleStepsHandler
{
	public function __construct(
		private EnvironmentRepository $environments,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	public function __invoke(ExpireStaleSteps $command): void
	{
		$now = $this->clock->now();
		foreach ($this->environments->all() as $environment) {
			if ($environment->expire($now)) {
				$this->environments->save($environment);
				$this->work->queue(new EndLeftoverWork($environment->projectKey()));
			}
		}
	}
}
