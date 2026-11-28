<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Environments, Application: the project has no environment yet.
 */
final class EnvironmentNotConfigured extends DomainException
{
	public static function of(string $project): self
	{
		return new self('The project "'.$project.'" has no environment yet. Describe it with barney:environments:configure.');
	}
}
