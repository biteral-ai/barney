<?php

declare(strict_types=1);

namespace App\Hosts\Domain\Host;

use App\Shared\Domain\Exception\DomainException;

/**
 * Hosts, Domain: a work host's own SSH key is trusted once. If the machine answers with another
 * key later, that is either a reinstalled machine or someone in the middle, and only the owner
 * can tell which: Barney refuses to connect and never replaces the key by itself.
 */
final class HostKeyAlreadyPinned extends DomainException
{
	public static function of(HostKey $key): self
	{
		return new self('The SSH key of "'.$key.'" is already trusted. If the machine was reinstalled, remove the host and add it again.');
	}
}
