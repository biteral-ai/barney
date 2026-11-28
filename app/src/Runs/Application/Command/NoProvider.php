<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Runs, Application: the project's environment names no AI provider.
 */
final class NoProvider extends DomainException
{
	public static function of(string $project): self
	{
		return new self('The environment of "'.$project.'" has no provider. Give it one with barney:environments:configure ... --provider=claude.');
	}
}
