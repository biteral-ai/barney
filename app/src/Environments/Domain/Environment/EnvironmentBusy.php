<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

use App\Shared\Domain\Exception\DomainException;

/**
 * Environments, Domain: another step is running on this environment.
 */
final class EnvironmentBusy extends DomainException
{
	public static function with(string $activity): self
	{
		return new self('The environment is busy ('.$activity.'). Wait for it to finish.');
	}
}
