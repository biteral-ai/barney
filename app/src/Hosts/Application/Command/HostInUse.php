<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Hosts, Application: a host some projects' environments are on cannot be removed.
 */
final class HostInUse extends DomainException
{
	/**
	 * @param list<string> $projects
	 */
	public static function by(array $projects): self
	{
		return new self('The environment of '.implode(', ', $projects).' '.(1 === \count($projects) ? 'is' : 'are').' on this host: remove '.(1 === \count($projects) ? 'that project' : 'those projects').' first.');
	}
}
