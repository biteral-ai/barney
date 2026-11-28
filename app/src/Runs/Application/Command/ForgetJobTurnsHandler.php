<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Runs, Application: handles ForgetJobTurnsCommand.
 */
#[AsCommandHandler]
final readonly class ForgetJobTurnsHandler
{
	public function __construct(private TurnRepository $turns)
	{
	}

	public function __invoke(ForgetJobTurnsCommand $command): void
	{
		$this->turns->removeOfJob(ProjectId::fromString($command->projectId), $command->jobId);
	}
}
