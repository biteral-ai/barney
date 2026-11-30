<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Providers, Application: a provider some projects still use cannot be removed.
 */
final class ProviderInUse extends DomainException
{
	/**
	 * @param list<string> $projects
	 */
	public static function by(array $projects): self
	{
		return new self('Used by '.implode(', ', $projects).': switch '.(1 === \count($projects) ? 'it' : 'them').' to another provider first, on '.(1 === \count($projects) ? 'its' : 'their').' page in Projects.');
	}
}
