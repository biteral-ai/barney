<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application port: who follows a step on a work host while it runs. It hears what
 * the step prints, and is asked about once a second whether the step goes on: answering false
 * ends it (the owner stopped it), on the host as well as here.
 */
interface StepFollower
{
	public function heard(string $output): void;

	public function goesOn(): bool;
}
