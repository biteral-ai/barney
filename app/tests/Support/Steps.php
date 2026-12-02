<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Environments\Application\Command\StepRunner;

/**
 * Does a step of a project's environment at once, as the worker would after the owner asked for it.
 */
trait Steps
{
	/**
	 * Answers why the step failed, null when it went well.
	 */
	protected static function runStep(string $project, string $step): ?string
	{
		return self::getContainer()->get(StepRunner::class)->now($project, $step);
	}
}
