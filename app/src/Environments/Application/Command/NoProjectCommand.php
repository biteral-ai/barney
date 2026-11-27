<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Environments, Application: the project's environment has no setup or start command to run.
 */
final class NoProjectCommand extends DomainException
{
	public static function of(string $project, string $which): self
	{
		return new self('The project "'.$project.'" has no '.$which.' command.');
	}
}
