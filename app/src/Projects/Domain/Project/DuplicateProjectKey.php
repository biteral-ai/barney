<?php

declare(strict_types=1);

namespace App\Projects\Domain\Project;

use App\Shared\Domain\Exception\DomainException;

/**
 * Projects, Domain: a project with this key already exists. Keys are unique because a person
 * names projects by key on the command line.
 */
final class DuplicateProjectKey extends DomainException
{
	public static function of(ProjectKey $key): self
	{
		return new self('A project with the key "'.$key.'" already exists.');
	}
}
