<?php

declare(strict_types=1);

namespace App\Hosts\Domain\Host;

use App\Shared\Domain\Exception\DomainException;

/**
 * Hosts, Domain: two work hosts cannot have the same key.
 */
final class DuplicateHostKey extends DomainException
{
	public static function of(HostKey $key): self
	{
		return new self('A host with the key "'.$key.'" already exists.');
	}
}
